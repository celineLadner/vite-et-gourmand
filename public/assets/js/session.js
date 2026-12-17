/**
 * État de la session côté navigateur : utilisateur connecté (ou null).
 * La source de vérité reste le serveur : cet état ne sert qu'à adapter l'affichage,
 * chaque script de l'API revérifie les droits.
 */
import { api, setCsrfToken, setSessionRefreshHandler } from "./api.js";

export const ROLE_LABELS = {
  user: "Client",
  employee: "Employé",
  admin: "Administrateur",
};

let user = null;
const listeners = new Set();

/** Applique une réponse de l'API d'authentification ({ user, csrfToken }). */
export function applySession(data) {
  user = data?.user ?? null;
  setCsrfToken(data?.csrfToken);
  listeners.forEach((listener) => listener(user));
}

setSessionRefreshHandler(applySession);

export function currentUser() {
  return user;
}

export function onSessionChange(listener) {
  listeners.add(listener);
}

export async function loadSession() {
  try {
    applySession(await api.get("auth/session.php"));
  } catch {
    applySession(null);
  }
}

export async function logout() {
  applySession(await api.post("auth/logout.php"));
}

/** Chemin de retour accepté après connexion : uniquement une page interne du site. */
export function safeReturnPath(value) {
  return typeof value === "string" && /^\/[a-z0-9\-/]*$/i.test(value) && !value.startsWith("//") ? value : null;
}
