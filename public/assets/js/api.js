/**
 * Client de l'API PHP : requêtes JSON vers /api/*.php.
 *
 * Les requêtes qui modifient des données (POST, PUT, DELETE, envoi de fichier) joignent le jeton anti-CSRF
 * de la session dans l'en-tête X-CSRF-Token.
 */

export class ApiError extends Error {
  constructor(message, status, details = {}) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.details = details;
  }
}

let csrfToken = null;
let onSessionRefreshed = null;

export function setCsrfToken(token) {
  csrfToken = token ?? null;
}

/** Fonction appelée quand l'état de la session a dû être relu (jeton expiré). */
export function setSessionRefreshHandler(handler) {
  onSessionRefreshed = handler;
}

async function request(method, endpoint, body, { signal, retried = false } = {}) {
  const options = {
    method,
    signal,
    credentials: "same-origin",
    headers: { Accept: "application/json" },
  };

  if (method !== "GET" && csrfToken) {
    options.headers["X-CSRF-Token"] = csrfToken;
  }
  if (body instanceof FormData) {
    // Envoi de fichier : le navigateur fixe lui-même l'en-tête multipart/form-data
    options.body = body;
  } else if (body !== undefined) {
    options.headers["Content-Type"] = "application/json";
    options.body = JSON.stringify(body);
  }

  let response;
  try {
    response = await fetch(`/api/${endpoint}`, options);
  } catch (error) {
    if (error.name === "AbortError") throw error;
    throw new ApiError("Le serveur est injoignable. Vérifiez votre connexion.", 0);
  }

  const data = await response.json().catch(() => ({}));

  // Jeton CSRF absent ou périmé (session expirée) : on relit la session puis on réessaie une fois
  if (response.status === 403 && data.code === "csrf" && !retried) {
    const session = await request("GET", "auth/session.php");
    setCsrfToken(session.csrfToken);
    onSessionRefreshed?.(session);
    return request(method, endpoint, body, { signal, retried: true });
  }

  if (!response.ok) {
    throw new ApiError(data.error || "Une erreur est survenue.", response.status, data);
  }
  return data;
}

export const api = {
  get: (endpoint, options) => request("GET", endpoint, undefined, options),
  post: (endpoint, body) => request("POST", endpoint, body),
  put: (endpoint, body) => request("PUT", endpoint, body),
  delete: (endpoint, body) => request("DELETE", endpoint, body),
  /** Envoi d'un fichier : formData contient le fichier (ex. formData.append("image", file)). */
  upload: (endpoint, formData) => request("POST", endpoint, formData),
};
