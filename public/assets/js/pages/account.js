/**
 * Espace personnel : point d'entrée commun aux clients, employés et administrateurs.
 * Les fonctionnalités de chaque rôle (commandes, gestion, statistiques) s'y ajouteront.
 */
import { currentUser, ROLE_LABELS } from "../session.js";
import { escapeHtml } from "../utils.js";

function formatPhone(phone) {
  return String(phone).replace(/(\d{2})(?=\d)/g, "$1 ");
}

export const accountPage = {
  title: "Mon espace",
  access: "auth",
  render: () => {
    const user = currentUser();

    return `
      <section class="page-hero">
        <div class="container">
          <span class="eyebrow">${escapeHtml(ROLE_LABELS[user.role] ?? "")}</span>
          <h1>Bonjour ${escapeHtml(user.firstName)}</h1>
          <p>Bienvenue dans votre espace Vite &amp; Gourmand.</p>
        </div>
      </section>

      <section class="section container account-grid">
        <article class="card account-card">
          <h2>Mes informations</h2>
          <dl class="account-details">
            <div><dt>Nom</dt><dd>${escapeHtml(user.firstName)} ${escapeHtml(user.lastName)}</dd></div>
            <div><dt>E-mail</dt><dd>${escapeHtml(user.email)}</dd></div>
            <div><dt>Téléphone</dt><dd>${escapeHtml(formatPhone(user.phone))}</dd></div>
            <div><dt>Adresse</dt><dd>${escapeHtml(user.address)}<br>${escapeHtml(user.postalCode)} ${escapeHtml(user.city)}</dd></div>
          </dl>
        </article>

        <article class="card account-card">
          <h2>Envie de vous régaler ?</h2>
          <p>Parcourez nos menus et commandez en quelques clics, nous nous occupons du reste.</p>
          <a class="button" href="#/menus">Voir nos menus</a>
        </article>
      </section>`;
  },
};
