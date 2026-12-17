/**
 * Espace de gestion : commandes.
 * - liste filtrable par statut et par client (mise à jour sans rechargement) ;
 * - détail : passage à l'état suivant, modification et annulation après contact du client ;
 * - modification : formulaire de commande en mode « équipe ».
 */
import { api, ApiError } from "../../api.js";
import { navigate, refresh } from "../../router.js";
import { formValues, showFieldErrors, clearFieldErrors, showFormMessage, whileSubmitting } from "../../components/forms.js";
import { renderContactFields, contactErrors, CONTACT_MODES } from "../../components/staff-contact.js";
import { showToast } from "../../components/toast.js";
import { renderForm, setupForm, renderHero } from "../order.js";
import { formatPhone } from "../account.js";
import {
  escapeHtml, formatDate, formatDateTime, formatPrice, formatTime, renderOrderStatus, renderStars, renderStatus,
} from "../../utils.js";
import { STAFF_ACCESS, renderStaffHero, debounce } from "./common.js";

const ORDERS_CRUMB = ["Commandes", "#/gestion/commandes"];

// --- Liste --------------------------------------------------------------------

function renderOrderRow(order) {
  return `
    <tr>
      <th scope="row"><a href="#/gestion/commandes/${order.id}">${escapeHtml(order.orderNumber)}</a></th>
      <td>${escapeHtml(order.customer.firstName)} ${escapeHtml(order.customer.lastName)}<br>
        <span class="table-muted">${escapeHtml(formatPhone(order.customer.phone))}</span></td>
      <td>${escapeHtml(order.menuTitle)}</td>
      <td>${escapeHtml(formatDate(order.deliveryDate))}<br>
        <span class="table-muted">${escapeHtml(formatTime(order.deliveryTime))} · ${escapeHtml(order.deliveryCity)}</span></td>
      <td class="table-number">${order.peopleCount}</td>
      <td class="table-number">${formatPrice(order.total)}</td>
      <td>${renderOrderStatus(order.status, order.statusLabel)}</td>
    </tr>`;
}

function renderOrdersTable(orders) {
  if (!orders.length) return renderStatus("Aucune commande ne correspond à ces critères.");
  return `
    <div class="table-wrapper" role="region" aria-labelledby="orders-caption" tabindex="0">
      <table class="data-table">
        <caption id="orders-caption" class="visually-hidden">Commandes : à traiter en premier, par date de livraison</caption>
        <thead>
          <tr>
            <th scope="col">N°</th><th scope="col">Client</th><th scope="col">Menu</th><th scope="col">Livraison</th>
            <th scope="col" class="table-number">Pers.</th><th scope="col" class="table-number">Total</th><th scope="col">Statut</th>
          </tr>
        </thead>
        <tbody>${orders.map(renderOrderRow).join("")}</tbody>
      </table>
    </div>`;
}

export const staffOrdersPage = {
  title: "Commandes",
  access: STAFF_ACCESS,

  render: ({ query }) => `
    ${renderStaffHero({ title: "Commandes", intro: "Retrouvez vite les commandes à traiter ou celles d'un client." })}
    <section class="section container">
      <form class="staff-filters" id="order-filters" role="search" aria-label="Filtrer les commandes">
        <div class="field">
          <label for="filter-status">Statut</label>
          <select id="filter-status" name="status">
            <option value="">Tous les statuts</option>
          </select>
        </div>
        <div class="field">
          <label for="filter-search">Client ou n° de commande</label>
          <input id="filter-search" name="search" type="search" maxlength="100" autocomplete="off"
            value="${escapeHtml(query.get("client") ?? "")}" placeholder="ex. Dupont, marie@…, VG-2026-0008">
        </div>
        <button class="button button-outline" type="reset">Effacer les filtres</button>
      </form>
      <p class="results-count" id="orders-count" role="status" aria-live="polite"></p>
      <div id="orders-results">${renderStatus("Chargement des commandes…")}</div>
    </section>`,

  async mount(root, { query }) {
    const form = root.querySelector("#order-filters");
    const select = form.elements.status;
    const results = root.querySelector("#orders-results");
    const count = root.querySelector("#orders-count");
    let requestId = 0;
    let statusesLoaded = false;

    const load = async () => {
      const status = select.value || (statusesLoaded ? "" : query.get("statut") ?? "");
      const search = form.elements.search.value.trim();
      const params = new URLSearchParams();
      if (status) params.set("statut", status);
      if (search) params.set("client", search);
      // Les filtres restent dans l'adresse (retour arrière, lien partagé) sans recharger la page
      const queryString = params.toString();
      history.replaceState(null, "", `#/gestion/commandes${queryString ? `?${queryString}` : ""}`);

      const id = ++requestId;
      try {
        const data = await api.get(`staff/orders.php?status=${encodeURIComponent(status)}&search=${encodeURIComponent(search)}`);
        if (id !== requestId) return; // une recherche plus récente a pris le relais

        if (!statusesLoaded) {
          select.innerHTML = `<option value="">Tous les statuts</option>` + data.statuses.map((item) =>
            `<option value="${escapeHtml(item.status)}">${escapeHtml(item.label)} (${data.counts[item.status]})</option>`).join("");
          select.value = status;
          statusesLoaded = true;
        }
        const total = data.orders.length;
        count.textContent = `${total} commande${total > 1 ? "s" : ""}`;
        results.innerHTML = renderOrdersTable(data.orders);
      } catch (error) {
        if (id !== requestId) return;
        count.textContent = "";
        results.innerHTML = renderStatus(error instanceof ApiError ? error.message : "Les commandes n'ont pas pu être chargées.", { error: true });
      }
    };

    select.addEventListener("change", load);
    form.elements.search.addEventListener("input", debounce(load));
    form.addEventListener("submit", (event) => { event.preventDefault(); load(); });
    form.addEventListener("reset", (event) => {
      event.preventDefault();
      select.value = "";
      form.elements.search.value = "";
      load();
    });
    await load();
  },
};

// --- Détail -------------------------------------------------------------------

function renderStatusActions(order) {
  if (!order.nextStatuses.length) return "";
  const afterDelivery = order.status === "delivered";

  return `
    <section class="card order-section staff-actions" aria-labelledby="actions-title">
      <h2 id="actions-title">Faire avancer la commande</h2>
      ${afterDelivery ? `<p class="field-help">Du matériel a-t-il été prêté ? Le client recevra alors un e-mail lui rappelant de le restituer sous 10 jours ouvrés (600 € de frais sinon).</p>` : ""}
      <div id="status-message"></div>
      <form id="status-form" novalidate>
        <div class="field">
          <label for="field-note">Note pour le suivi (facultative)</label>
          <p class="field-help" id="field-note-help">Visible par le client dans le suivi de sa commande.</p>
          <textarea id="field-note" name="note" rows="2" maxlength="500" aria-describedby="field-note-help"></textarea>
        </div>
        <div class="order-actions">
          ${order.nextStatuses.map((next) => `
            <button class="button${next.status === "completed" && afterDelivery ? " button-outline" : ""}" type="submit" name="status" value="${escapeHtml(next.status)}">
              ${escapeHtml(next.action)}
            </button>`).join("")}
        </div>
      </form>
    </section>`;
}

function renderEditActions(order) {
  if (!order.canStaffEdit) return "";
  return `
    <section class="card order-section" aria-labelledby="edit-title">
      <h2 id="edit-title">Modifier ou annuler</h2>
      <p class="field-help">Uniquement après avoir contacté le client par téléphone ou par e-mail.</p>
      <div class="order-actions">
        <a class="button button-outline" href="#/gestion/commandes/${order.id}/modifier">Modifier la commande</a>
        <button class="button button-outline" type="button" id="cancel-toggle" aria-expanded="false" aria-controls="staff-cancel">Annuler la commande</button>
      </div>
      <div class="cancel-confirm" id="staff-cancel" hidden>
        <div id="cancel-message"></div>
        <form id="cancel-form" novalidate>
          ${renderContactFields({ reasonLabel: "Motif de l'annulation" })}
          <div class="order-actions">
            <button class="button button-danger" type="submit">Confirmer l'annulation</button>
            <button class="button button-outline" type="button" id="cancel-keep">Ne pas annuler</button>
          </div>
        </form>
      </div>
    </section>`;
}

function renderHistory(order) {
  return `
    <ol class="timeline">
      ${order.history.map((step, index) => `
        <li class="timeline-step${index === order.history.length - 1 ? " is-current" : ""}">
          <span class="timeline-dot" aria-hidden="true"></span>
          <p class="timeline-label"><strong>${escapeHtml(step.label)}</strong></p>
          <p class="timeline-date"><time datetime="${escapeHtml(step.changedAt.replace(" ", "T"))}">${escapeHtml(formatDateTime(step.changedAt))}</time>${step.author ? ` · par ${escapeHtml(step.author)}` : ""}</p>
          ${step.note ? `<p class="timeline-note">${escapeHtml(step.note)}</p>` : ""}
        </li>`).join("")}
    </ol>`;
}

function renderStaffOrder(order) {
  const { delivery, price, customer } = order;
  const contactLabel = CONTACT_MODES.find((mode) => mode.value === order.cancellationContact)?.summary;

  return `
    <div class="order-detail-header">
      <div>
        <p class="eyebrow">Commande ${escapeHtml(order.orderNumber)}</p>
        <h2 class="order-detail-title">${escapeHtml(order.menu.title)}</h2>
        <p class="field-help">Passée le ${escapeHtml(formatDateTime(order.createdAt))}</p>
      </div>
      ${renderOrderStatus(order.status, order.statusLabel)}
    </div>

    ${order.status === "cancelled" && order.cancellationReason ? `
      <p class="notice"><strong>Motif d'annulation${contactLabel ? ` (client contacté ${escapeHtml(contactLabel)})` : ""} :</strong>
        ${escapeHtml(order.cancellationReason)}</p>` : ""}
    ${order.equipmentLoan && order.status === "awaiting_equipment" ? `
      <p class="notice"><strong>Matériel prêté :</strong> à restituer sous 10 jours ouvrés après la livraison, sinon 600 € de frais.</p>` : ""}

    <div class="order-detail-grid">
      ${renderStatusActions(order)}
      <section class="card order-section" aria-labelledby="customer-title">
        <h2 id="customer-title">Client</h2>
        <dl class="account-details">
          <div><dt>Nom</dt><dd>${escapeHtml(customer.firstName)} ${escapeHtml(customer.lastName)}</dd></div>
          <div><dt>Téléphone</dt><dd><a href="tel:${escapeHtml(customer.phone)}">${escapeHtml(formatPhone(customer.phone))}</a></dd></div>
          <div><dt>E-mail</dt><dd><a href="mailto:${escapeHtml(customer.email)}">${escapeHtml(customer.email)}</a></dd></div>
        </dl>
      </section>
    </div>

    ${renderEditActions(order)}

    <div class="order-detail-grid">
      <section class="card order-section" aria-labelledby="delivery-title">
        <h2 id="delivery-title">La prestation</h2>
        <dl class="account-details">
          <div><dt>Date et heure</dt><dd>${escapeHtml(formatDate(delivery.date))} à ${escapeHtml(formatTime(delivery.time))}</dd></div>
          <div><dt>Adresse</dt><dd>${escapeHtml(delivery.address)}<br>${escapeHtml(delivery.postalCode)} ${escapeHtml(delivery.city)}</dd></div>
          ${delivery.notes ? `<div><dt>Précisions sur le lieu</dt><dd>${escapeHtml(delivery.notes)}</dd></div>` : ""}
          <div><dt>Nombre de personnes</dt><dd>${order.peopleCount}</dd></div>
        </dl>
      </section>
      <section class="card order-section" aria-labelledby="price-title">
        <h2 id="price-title">Le prix</h2>
        <dl class="summary-lines">
          <div><dt>Menu pour ${order.peopleCount} personnes</dt><dd>${formatPrice(price.menuPrice)}</dd></div>
          ${price.discount > 0 ? `<div class="summary-discount"><dt>Remise de 10 %</dt><dd>− ${formatPrice(price.discount)}</dd></div>` : ""}
          <div><dt>Livraison${delivery.distanceKm > 0 ? ` (${String(delivery.distanceKm).replace(".", ",")} km)` : ""}</dt>
            <dd>${price.deliveryFee > 0 ? formatPrice(price.deliveryFee) : "Offerte"}</dd></div>
          <div class="summary-total"><dt>Total</dt><dd>${formatPrice(price.total)}</dd></div>
        </dl>
      </section>
    </div>

    <section class="card order-section" aria-labelledby="history-title">
      <h2 id="history-title">Historique</h2>
      ${renderHistory(order)}
    </section>

    ${order.review ? `
      <section class="card order-section" aria-labelledby="review-title">
        <h2 id="review-title">Avis du client</h2>
        <p>${renderStars(order.review.rating)}</p>
        <blockquote class="review-quote">${escapeHtml(order.review.comment)}</blockquote>
        <p class="field-help">Statut : ${escapeHtml(order.review.statusLabel)} · <a href="#/gestion/avis">Modérer les avis</a></p>
      </section>` : ""}`;
}

function mountStatusForm(container, order) {
  const form = container.querySelector("#status-form");
  if (!form) return;
  const message = container.querySelector("#status-message");

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const button = event.submitter;
    form.querySelectorAll("button").forEach((item) => { item.disabled = true; });
    try {
      const result = await api.post("staff/order-status.php", { orderId: order.id, status: button.value, note: form.elements.note.value });
      showToast(result.message);
      refresh();
    } catch (error) {
      form.querySelectorAll("button").forEach((item) => { item.disabled = false; });
      showFormMessage(message, error instanceof ApiError ? error.message : "Le changement d'état a échoué. Merci de réessayer.");
    }
  });
}

function mountCancelForm(container, order) {
  const toggle = container.querySelector("#cancel-toggle");
  if (!toggle) return;
  const panel = container.querySelector("#staff-cancel");
  const form = container.querySelector("#cancel-form");
  const message = container.querySelector("#cancel-message");

  const setOpen = (open) => {
    panel.hidden = !open;
    toggle.setAttribute("aria-expanded", String(open));
    (open ? form.querySelector("input[name=contactMode]") : toggle).focus();
  };
  toggle.addEventListener("click", () => setOpen(panel.hidden));
  container.querySelector("#cancel-keep").addEventListener("click", () => setOpen(false));

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    showFormMessage(message, "");
    clearFieldErrors(form);
    const values = formValues(form);
    if (showFieldErrors(form, contactErrors(values))) return;

    try {
      const result = await whileSubmitting(form, () => api.post("staff/cancel-order.php", { orderId: order.id, ...values }));
      showToast(result.message);
      refresh();
    } catch (error) {
      if (error instanceof ApiError && error.status === 422 && showFieldErrors(form, error.details.errors)) return;
      showFormMessage(message, error instanceof ApiError ? error.message : "L'annulation a échoué. Merci de réessayer.");
    }
  });
}

export const staffOrderPage = {
  title: "Commande",
  access: STAFF_ACCESS,

  render: () => `
    ${renderStaffHero({ title: "Commande", crumbs: [ORDERS_CRUMB] })}
    <section class="section container order-detail" id="order-detail">${renderStatus("Chargement de la commande…")}</section>`,

  async mount(root, { id }) {
    const container = root.querySelector("#order-detail");
    let order;
    try {
      ({ order } = await api.get(`staff/orders.php?id=${encodeURIComponent(id)}`));
    } catch (error) {
      container.innerHTML = `
        ${renderStatus(error instanceof ApiError ? error.message : "La commande n'a pas pu être chargée.", { error: true })}
        <p class="confirmation-actions"><a class="button" href="#/gestion/commandes">Retour aux commandes</a></p>`;
      return;
    }

    document.title = `Commande ${order.orderNumber} | Vite & Gourmand`;
    root.querySelector("h1").textContent = `Commande ${order.orderNumber}`;
    root.querySelector(".breadcrumb [aria-current]").textContent = order.orderNumber;
    container.innerHTML = renderStaffOrder(order);
    mountStatusForm(container, order);
    mountCancelForm(container, order);
  },
};

// --- Modification -------------------------------------------------------------

export const staffOrderEditPage = {
  title: "Modifier une commande",
  access: STAFF_ACCESS,

  render: ({ id }) => `
    ${renderHero({
      breadcrumb: [["Mon espace", "#/mon-espace"], ORDERS_CRUMB, ["Commande", `#/gestion/commandes/${encodeURIComponent(id)}`]],
      title: "Modifier la commande",
      intro: "Après avoir contacté le client : tout est modifiable sauf le menu.",
    })}
    <section class="section container" id="order-root">${renderStatus("Chargement de la commande…")}</section>`,

  async mount(root, { id }) {
    const container = root.querySelector("#order-root");
    let order;
    try {
      ({ order } = await api.get(`staff/orders.php?id=${encodeURIComponent(id)}`));
    } catch (error) {
      container.innerHTML = renderStatus(error instanceof ApiError ? error.message : "La commande n'a pas pu être chargée.", { error: true });
      return;
    }

    if (!order.canStaffEdit) {
      container.innerHTML = `
        ${renderStatus("Cette commande est déjà partie en livraison, terminée ou annulée : elle ne peut plus être modifiée.", { error: true })}
        <p class="confirmation-actions"><a class="button" href="#/gestion/commandes/${order.id}">Retour à la commande</a></p>`;
      return;
    }

    container.innerHTML = renderForm({
      ...order.customer,
      deliveryAddress: order.delivery.address,
      deliveryPostalCode: order.delivery.postalCode,
      deliveryCity: order.delivery.city,
      deliveryDate: order.delivery.date,
      deliveryTime: order.delivery.time,
      notes: order.delivery.notes,
      peopleCount: order.peopleCount,
    }, { menu: order.menu, staff: true });

    await setupForm(root, {
      fixedMenu: order.menu,
      originalDate: order.delivery.date,
      staff: true,
      async submit(payload) {
        await api.put(`staff/orders.php?id=${order.id}`, payload);
        showToast(`La commande ${order.orderNumber} a été modifiée. Le client a reçu le nouveau récapitulatif.`);
        navigate(`/gestion/commandes/${order.id}`, { replace: true });
      },
    });
  },
};
