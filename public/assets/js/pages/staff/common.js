/**
 * Éléments communs aux pages de l'espace de gestion (employé et administrateur).
 */
import { escapeHtml } from "../../utils.js";

/** Rôles qui ont accès à l'espace de gestion (l'API revérifie toujours les droits). */
export const STAFF_ACCESS = ["employee", "admin"];

/**
 * En-tête de page avec fil d'Ariane : Mon espace › (rubriques) › page.
 * crumbs : [[libellé, lien], …] entre « Mon espace » et la page courante.
 */
export function renderStaffHero({ title, intro = "", crumbs = [] }) {
  return `
    <section class="page-hero page-hero-compact">
      <div class="container">
        <nav class="breadcrumb" aria-label="Fil d'Ariane">
          <ol>
            <li><a href="#/mon-espace">Mon espace</a></li>
            ${crumbs.map(([label, href]) => `<li><a href="${href}">${escapeHtml(label)}</a></li>`).join("")}
            <li aria-current="page">${escapeHtml(title)}</li>
          </ol>
        </nav>
        <h1>${escapeHtml(title)}</h1>
        ${intro ? `<p>${escapeHtml(intro)}</p>` : ""}
      </div>
    </section>`;
}

/**
 * Demande de confirmation affichée sur place (pas de boîte de dialogue du navigateur) :
 * le focus va sur « Non », l'action destructrice demande un second clic volontaire.
 */
export function askConfirmation(container, { message, confirmLabel, onConfirm, returnFocus }) {
  container.innerHTML = `
    <div class="cancel-confirm" role="group" aria-label="Confirmation">
      <p><strong>${escapeHtml(message)}</strong></p>
      <div class="order-actions">
        <button class="button button-danger" type="button" data-confirm>${escapeHtml(confirmLabel)}</button>
        <button class="button button-outline" type="button" data-cancel>Non, annuler</button>
      </div>
    </div>`;

  const close = () => {
    container.innerHTML = "";
    returnFocus?.focus();
  };
  container.querySelector("[data-cancel]").addEventListener("click", close);
  container.querySelector("[data-confirm]").addEventListener("click", async (event) => {
    event.currentTarget.disabled = true;
    try {
      await onConfirm();
    } finally {
      if (container.isConnected) container.innerHTML = "";
    }
  });
  container.querySelector("[data-cancel]").focus();
}

/** Délai avant de lancer une recherche pendant la saisie (évite une requête par touche). */
export function debounce(callback, delay = 300) {
  let timer = null;
  return (...args) => {
    clearTimeout(timer);
    timer = setTimeout(() => callback(...args), delay);
  };
}
