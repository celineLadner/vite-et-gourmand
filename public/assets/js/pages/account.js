/**
 * Espace personnel.
 * - Client : ses commandes (statut, accès au détail) et ses informations personnelles.
 * - Employé et administrateur : tableau de bord de l'espace de gestion (commandes, avis, menus, plats, horaires).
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

const STAFF_TOOLS = [
  { href: "#/gestion/commandes", title: "Commandes", text: "Suivre, faire avancer, modifier ou annuler les commandes.", counter: "orders" },
  { href: "#/gestion/avis", title: "Avis clients", text: "Valider ou refuser les avis avant publication.", counter: "reviews" },
  { href: "#/gestion/menus", title: "Menus", text: "Créer et modifier les menus, leur galerie, leur stock." },
  { href: "#/gestion/plats", title: "Plats", text: "Gérer les entrées, plats, desserts et leurs allergènes." },
  { href: "#/gestion/horaires", title: "Horaires", text: "Modifier les horaires d'ouverture affichés sur le site." },
];

/** Outils réservés à l'administrateur (en plus de ceux de l'employé). */
const ADMIN_TOOLS = [
  { href: "#/administration/statistiques", title: "Statistiques", text: "Commandes et chiffre d'affaires par menu, par période." },
  { href: "#/administration/employes", title: "Comptes employés", text: "Créer, désactiver ou réactiver les comptes des employés." },
];

function renderStaffTools(isAdmin) {
  const tools = isAdmin ? [...ADMIN_TOOLS, ...STAFF_TOOLS] : STAFF_TOOLS;
  return `
    <section class="account-orders" aria-labelledby="tools-title">
      <h2 id="tools-title">Espace de gestion</h2>
      <ul class="staff-tools">
        ${tools.map((tool) => `
          <li class="order-card staff-tool">
            <div class="order-card-header">
              <h3><a href="${tool.href}">${tool.title}</a></h3>
              ${tool.counter ? `<span class="staff-counter" data-counter="${tool.counter}" hidden></span>` : ""}
            </div>
            <p class="order-card-meta">${tool.text}</p>
          </li>`).join("")}
      </ul>
    </section>`;
}

/** Compteurs « à traiter » du tableau de bord (les liens restent utilisables si le chargement échoue). */
async function loadStaffCounters(root) {
  const [orders, reviews] = await Promise.allSettled([
    api.get("staff/orders.php?status=pending"),
    api.get("staff/reviews.php?status=pending"),
  ]);
  const show = (name, count, label) => {
    const badge = root.querySelector(`[data-counter="${name}"]`);
    if (!badge || count === 0) return;
    badge.textContent = `${count} ${label}`;
    badge.hidden = false;
  };
  if (orders.status === "fulfilled") show("orders", orders.value.counts.pending, "à valider");
  if (reviews.status === "fulfilled") show("reviews", reviews.value.counts.pending, "à modérer");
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
          : renderStaffTools(user.role === "admin")}
        <div class="account-side">${renderProfileCard(user)}</div>
      </section>`;
  },

  async mount(root) {
    const list = root.querySelector("#orders-list");
    if (!list) {
      await loadStaffCounters(root);
      return;
    }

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
