/**
 * Espace personnel.
 * - Client : ses commandes (statut, accès au détail) et ses informations personnelles.
 * - Employé et administrateur : leurs outils de gestion s'ajouteront ici.
 */
import { api, ApiError } from "../api.js";
import { currentUser, ROLE_LABELS } from "../session.js";
import { escapeHtml, formatDate, formatPrice, formatTime, renderOrderStatus, renderStatus } from "../utils.js";

export function formatPhone(phone) {
  return String(phone).replace(/(\d{2})(?=\d)/g, "$1 ");
}

function renderProfileCard(user) {
  return `
    <article class="card account-card">
      <h2>Mes informations</h2>
      <dl class="account-details">
        <div><dt>Nom</dt><dd>${escapeHtml(user.firstName)} ${escapeHtml(user.lastName)}</dd></div>
        <div><dt>E-mail</dt><dd>${escapeHtml(user.email)}</dd></div>
        <div><dt>Téléphone</dt><dd>${escapeHtml(formatPhone(user.phone))}</dd></div>
        <div><dt>Adresse</dt><dd>${escapeHtml(user.address)}<br>${escapeHtml(user.postalCode)} ${escapeHtml(user.city)}</dd></div>
      </dl>
      <a class="button button-outline" href="#/mon-espace/profil">Modifier mes informations</a>
    </article>`;
}

function renderOrderCard(order) {
  return `
    <li class="order-card">
      <div class="order-card-header">
        <h3><a href="#/mon-espace/commande/${order.id}">${escapeHtml(order.menu.title)}<span class="visually-hidden">, commande ${escapeHtml(order.orderNumber)}</span></a></h3>
        ${renderOrderStatus(order.status, order.statusLabel)}
      </div>
      <p class="order-card-meta">
        <span>N° ${escapeHtml(order.orderNumber)}</span>
        <span>Livraison le ${escapeHtml(formatDate(order.deliveryDate))} à ${escapeHtml(formatTime(order.deliveryTime))}</span>
        <span>${order.peopleCount} personnes</span>
        <span><strong>${formatPrice(order.total)}</strong></span>
      </p>
      ${order.canEdit ? '<p class="order-card-hint">Modifiable ou annulable tant que notre équipe ne l\'a pas acceptée.</p>' : ""}
      ${order.canReview ? '<p class="order-card-hint order-card-review">Votre avis nous intéresse : donnez une note à cette prestation.</p>' : ""}
    </li>`;
}

export const accountPage = {
  title: "Mon espace",
  access: "auth",
  render: () => {
    const user = currentUser();
    const isCustomer = user.role === "user";

    return `
      <section class="page-hero">
        <div class="container">
          <span class="eyebrow">${escapeHtml(ROLE_LABELS[user.role] ?? "")}</span>
          <h1>Bonjour ${escapeHtml(user.firstName)}</h1>
          <p>Bienvenue dans votre espace Vite &amp; Gourmand.</p>
        </div>
      </section>

      <section class="section container account-grid">
        ${isCustomer
          ? `<section class="account-orders" aria-labelledby="orders-title">
               <div class="section-header-inline">
                 <h2 id="orders-title">Mes commandes</h2>
                 <a class="button button-accent" href="#/menus">Commander un menu</a>
               </div>
               <div id="orders-list">${renderStatus("Chargement de vos commandes…")}</div>
             </section>`
          : `<article class="card account-card">
               <h2>Votre espace de gestion</h2>
               <p>Les outils de gestion des menus, des commandes et des avis seront disponibles ici.</p>
             </article>`}
        <div class="account-side">${renderProfileCard(user)}</div>
      </section>`;
  },

  async mount(root) {
    const list = root.querySelector("#orders-list");
    if (!list) return;

    try {
      const { orders } = await api.get("account/orders.php");
      list.innerHTML = orders.length
        ? `<ul class="order-list">${orders.map(renderOrderCard).join("")}</ul>`
        : `${renderStatus("Vous n'avez pas encore passé de commande.")}
           <p class="confirmation-actions"><a class="button" href="#/menus">Découvrir nos menus</a></p>`;
    } catch (error) {
      list.innerHTML = renderStatus(error instanceof ApiError ? error.message : "Vos commandes n'ont pas pu être chargées.", { error: true });
    }
  },
};
