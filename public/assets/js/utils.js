/**
 * Fonctions utilitaires partagées.
 */

const HTML_ESCAPES = { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" };

/**
 * Échappe une valeur avant de l'insérer dans du HTML (protection XSS).
 * Toute donnée venant de l'API ou de l'utilisateur doit passer par cette fonction.
 */
export function escapeHtml(value) {
  return String(value ?? "").replace(/[&<>"']/g, (character) => HTML_ESCAPES[character]);
}

const priceFormatter = new Intl.NumberFormat("fr-FR", { style: "currency", currency: "EUR" });

export function formatPrice(amount) {
  return priceFormatter.format(Number(amount));
}

/** "09:00" → "9 h", "18:30" → "18 h 30" (typographie française). */
export function formatTime(time) {
  const [hours, minutes] = String(time).split(":").map(Number);
  return minutes ? `${hours} h ${String(minutes).padStart(2, "0")}` : `${hours} h`;
}

/** Étoiles de notation, avec une alternative textuelle pour les lecteurs d'écran. */
export function renderStars(rating) {
  const value = Math.max(0, Math.min(5, Number(rating)));
  return `<span class="stars" role="img" aria-label="Note : ${value} sur 5">${"★".repeat(value)}${"☆".repeat(5 - value)}</span>`;
}

/** Bloc d'état (chargement, liste vide, erreur). */
export function renderStatus(message, { error = false } = {}) {
  return `<p class="status-message${error ? " is-error" : ""}" ${error ? 'role="alert"' : 'role="status"'}>${escapeHtml(message)}</p>`;
}
