/**
 * Détail d'une commande dans l'espace client :
 * prestation, prix, suivi des états (après acceptation), modification / annulation (tant qu'elle est en attente)
 * et avis (une fois terminée).
 */
import { api, ApiError } from "../api.js";
import { refresh } from "../router.js";
import { formValues, showFieldErrors, showFormMessage, whileSubmitting, clearFieldErrors } from "../components/forms.js";
import { showToast } from "../components/toast.js";
import { formatPhone } from "./account.js";
import {
  escapeHtml, formatDate, formatDateTime, formatPrice, formatTime, renderOrderStatus, renderStars, renderStatus,
} from "../utils.js";

const REVIEW_MIN_LENGTH = 10;

function renderTracking(order) {
  if (order.status === "pending") {
    return `<p class="field-help">Le suivi sera disponible dès que notre équipe aura accepté votre commande.</p>`;
  }
  return `
    <ol class="timeline">
      ${order.history.map((step, index) => `
        <li class="timeline-step${index === order.history.length - 1 ? " is-current" : ""}">
          <span class="timeline-dot" aria-hidden="true"></span>
          <p class="timeline-label"><strong>${escapeHtml(step.label)}</strong>${index === order.history.length - 1 ? '<span class="visually-hidden"> (état actuel)</span>' : ""}</p>
          <p class="timeline-date"><time datetime="${escapeHtml(step.changedAt.replace(" ", "T"))}">${escapeHtml(formatDateTime(step.changedAt))}</time></p>
          ${step.note ? `<p class="timeline-note">${escapeHtml(step.note)}</p>` : ""}
        </li>`).join("")}
    </ol>`;
}

function renderReviewSection(order) {
  if (order.review) {
    return `
      <section class="card order-section" aria-labelledby="review-title">
        <h2 id="review-title">Votre avis</h2>
        <p>${renderStars(order.review.rating)}</p>
        <blockquote class="review-quote">${escapeHtml(order.review.comment)}</blockquote>
        <p class="field-help">Statut : ${escapeHtml(order.review.statusLabel)}</p>
      </section>`;
  }
  if (!order.canReview) return "";

  return `
    <section class="card order-section" aria-labelledby="review-title">
      <h2 id="review-title">Donner mon avis</h2>
      <p>Votre avis aide d'autres clients à choisir. Il sera publié après validation par notre équipe.</p>
      <div id="review-message"></div>
      <form id="review-form" novalidate>
        <fieldset class="rating-field" aria-describedby="field-rating-error">
          <legend>Votre note <span class="required" aria-hidden="true">*</span></legend>
          <div class="rating-options">
            ${[1, 2, 3, 4, 5].map((value) => `
              <input type="radio" id="rating-${value}" name="rating" value="${value}">
              <label for="rating-${value}"><span aria-hidden="true">${"★".repeat(value)}</span><span class="visually-hidden">${value} étoile${value > 1 ? "s" : ""} sur 5</span></label>`).join("")}
          </div>
          <p class="field-error" id="field-rating-error"></p>
        </fieldset>
        <div class="field">
          <label for="field-comment">Votre commentaire <span class="required" aria-hidden="true">*</span></label>
          <p class="field-help" id="field-comment-help">Entre ${REVIEW_MIN_LENGTH} et 1 000 caractères.</p>
          <textarea id="field-comment" name="comment" rows="4" maxlength="1000" required aria-describedby="field-comment-help field-comment-error"></textarea>
          <p class="field-error" id="field-comment-error"></p>
        </div>
        <button class="button" type="submit">Envoyer mon avis</button>
      </form>
    </section>`;
}

function renderOrder(order) {
  const { delivery, price } = order;

  return `
    <div class="order-detail-header">
      <div>
        <p class="eyebrow">Commande ${escapeHtml(order.orderNumber)}</p>
        <h2 class="order-detail-title"><a href="#/menu/${encodeURIComponent(order.menu.slug)}">${escapeHtml(order.menu.title)}</a></h2>
        <p class="field-help">Passée le ${escapeHtml(formatDateTime(order.createdAt))}</p>
      </div>
      ${renderOrderStatus(order.status, order.statusLabel)}
    </div>

    ${order.canEdit ? `
      <div class="order-actions" id="order-actions">
        <a class="button" href="#/mon-espace/commande/${order.id}/modifier">Modifier la commande</a>
        <button class="button button-outline" type="button" id="cancel-toggle" aria-expanded="false" aria-controls="cancel-confirm">Annuler la commande</button>
      </div>
      <div class="cancel-confirm" id="cancel-confirm" hidden>
        <p><strong>Voulez-vous vraiment annuler cette commande ?</strong> Cette action est définitive.</p>
        <div class="order-actions">
          <button class="button button-danger" type="button" id="cancel-confirm-button">Oui, annuler la commande</button>
          <button class="button button-outline" type="button" id="cancel-keep">Non, la conserver</button>
        </div>
      </div>
      <div id="cancel-message"></div>` : ""}

    ${order.status === "awaiting_equipment" ? `
      <p class="notice"><strong>Matériel à restituer :</strong> merci de nous contacter pour organiser le retour du matériel prêté.
        Sans restitution sous 10 jours ouvrés, des frais de 600 € seront facturés (voir les <a href="#/cgv">conditions générales de vente</a>).</p>` : ""}
    ${order.status === "cancelled" && order.cancellationReason ? `<p class="notice"><strong>Motif d'annulation :</strong> ${escapeHtml(order.cancellationReason)}</p>` : ""}

    <div class="order-detail-grid">
      <section class="card order-section" aria-labelledby="delivery-title">
        <h2 id="delivery-title">La prestation</h2>
        <dl class="account-details">
          <div><dt>Date et heure</dt><dd>${escapeHtml(formatDate(delivery.date))} à ${escapeHtml(formatTime(delivery.time))}</dd></div>
          <div><dt>Adresse</dt><dd>${escapeHtml(delivery.address)}<br>${escapeHtml(delivery.postalCode)} ${escapeHtml(delivery.city)}</dd></div>
          ${delivery.notes ? `<div><dt>Précisions sur le lieu</dt><dd>${escapeHtml(delivery.notes)}</dd></div>` : ""}
          <div><dt>Nombre de personnes</dt><dd>${order.peopleCount}</dd></div>
          <div><dt>Contact</dt><dd>${escapeHtml(order.customer.firstName)} ${escapeHtml(order.customer.lastName)}<br>
            ${escapeHtml(order.customer.email)}<br>${escapeHtml(formatPhone(order.customer.phone))}</dd></div>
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

    <section class="card order-section" aria-labelledby="tracking-title">
      <h2 id="tracking-title">Suivi de la commande</h2>
      ${renderTracking(order)}
    </section>

    ${renderReviewSection(order)}`;
}

export const accountOrderPage = {
  title: "Ma commande",
  access: ["user"],

  render: () => `
    <section class="page-hero page-hero-compact">
      <div class="container">
        <nav class="breadcrumb" aria-label="Fil d'Ariane">
          <ol>
            <li><a href="#/mon-espace">Mon espace</a></li>
            <li aria-current="page">Commande</li>
          </ol>
        </nav>
        <h1>Ma commande</h1>
      </div>
    </section>
    <section class="section container order-detail" id="order-detail">${renderStatus("Chargement de la commande…")}</section>`,

  async mount(root, { id }) {
    const container = root.querySelector("#order-detail");
    let order;
    try {
      ({ order } = await api.get(`account/orders.php?id=${encodeURIComponent(id)}`));
    } catch (error) {
      container.innerHTML = `
        ${renderStatus(error instanceof ApiError ? error.message : "La commande n'a pas pu être chargée.", { error: true })}
        <p class="confirmation-actions"><a class="button" href="#/mon-espace">Retour à mon espace</a></p>`;
      return;
    }

    document.title = `Commande ${order.orderNumber} | Vite & Gourmand`;
    container.innerHTML = renderOrder(order);
    mountCancellation(container, order);
    mountReviewForm(container, order);
  },
};

function mountCancellation(container, order) {
  const toggle = container.querySelector("#cancel-toggle");
  if (!toggle) return;
  const panel = container.querySelector("#cancel-confirm");
  const message = container.querySelector("#cancel-message");

  const setOpen = (open) => {
    panel.hidden = !open;
    toggle.setAttribute("aria-expanded", String(open));
    (open ? container.querySelector("#cancel-keep") : toggle).focus();
  };

  toggle.addEventListener("click", () => setOpen(panel.hidden));
  container.querySelector("#cancel-keep").addEventListener("click", () => setOpen(false));
  container.querySelector("#cancel-confirm-button").addEventListener("click", async (event) => {
    const button = event.currentTarget;
    button.disabled = true;
    try {
      await api.post("account/cancel-order.php", { orderId: order.id });
      showToast(`La commande ${order.orderNumber} a été annulée.`);
      refresh();
    } catch (error) {
      button.disabled = false;
      showFormMessage(message, error instanceof ApiError ? error.message : "L'annulation a échoué. Merci de réessayer.");
    }
  });
}

function mountReviewForm(container, order) {
  const form = container.querySelector("#review-form");
  if (!form) return;
  const message = container.querySelector("#review-message");

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    clearFieldErrors(form);
    const { rating, comment } = formValues(form);

    const errors = {};
    if (!rating) errors.rating = "Choisissez une note entre 1 et 5 étoiles.";
    if (comment.trim().length < REVIEW_MIN_LENGTH) errors.comment = `Votre commentaire doit contenir au moins ${REVIEW_MIN_LENGTH} caractères.`;
    if (Object.keys(errors).length) {
      showErrors(form, errors);
      return;
    }

    try {
      const result = await whileSubmitting(form, () => api.post("reviews.php", { orderId: order.id, rating: Number(rating), comment }));
      showToast(result.message);
      refresh();
    } catch (error) {
      if (error instanceof ApiError && error.status === 422) {
        showErrors(form, error.details.errors);
        return;
      }
      showFormMessage(message, error instanceof ApiError ? error.message : "Votre avis n'a pas pu être envoyé.");
    }
  });
}

/** Les boutons radio de la note n'ont pas d'élément unique : leur erreur est gérée à part. */
function showErrors(form, errors) {
  const { rating, ...others } = errors;
  // showFieldErrors efface d'abord toutes les erreurs : la note est traitée ensuite
  showFieldErrors(form, others);
  form.querySelector("#field-rating-error").textContent = rating ?? "";
  form.querySelector(".rating-field").toggleAttribute("data-invalid", Boolean(rating));
  // La note est le premier champ du formulaire : le focus y va en priorité
  if (rating) form.querySelector("#rating-1").focus();
}
