/**
 * Espace de gestion : modération des avis. Seuls les avis validés sont publiés sur la page d'accueil.
 */
import { api, ApiError } from "../../api.js";
import { showToast } from "../../components/toast.js";
import { escapeHtml, formatDateTime, renderStars, renderStatus } from "../../utils.js";
import { STAFF_ACCESS, renderStaffHero } from "./common.js";

const FILTERS = [
  ["pending", "À modérer"],
  ["approved", "Publiés"],
  ["rejected", "Refusés"],
  ["", "Tous"],
];
const STATUS_LABELS = { pending: "À modérer", approved: "Publié", rejected: "Refusé" };

function renderReview(review) {
  return `
    <li class="card review-admin">
      <div class="review-admin-header">
        <p>${renderStars(review.rating)}</p>
        <span class="tag${review.status === "pending" ? " tag-warning" : ""}">${STATUS_LABELS[review.status]}</span>
      </div>
      <blockquote class="review-quote">${escapeHtml(review.comment)}</blockquote>
      <p class="table-muted">
        ${escapeHtml(review.customer)} (publié sous « ${escapeHtml(review.publicAuthor)} ») ·
        ${escapeHtml(review.order.menu)} · <a href="#/gestion/commandes/${review.order.id}">commande ${escapeHtml(review.order.orderNumber)}</a> ·
        le ${escapeHtml(formatDateTime(review.createdAt))}
      </p>
      ${review.moderator ? `<p class="table-muted">Décision de ${escapeHtml(review.moderator)} le ${escapeHtml(formatDateTime(review.moderatedAt))}</p>` : ""}
      <div class="table-actions">
        ${review.status !== "approved" ? `<button class="button button-small" type="button" data-review="${review.id}" data-decision="approve">Valider et publier<span class="visually-hidden"> l'avis de ${escapeHtml(review.publicAuthor)}</span></button>` : ""}
        ${review.status !== "rejected" ? `<button class="button button-small button-outline" type="button" data-review="${review.id}" data-decision="reject">${review.status === "approved" ? "Retirer du site" : "Refuser"}<span class="visually-hidden"> l'avis de ${escapeHtml(review.publicAuthor)}</span></button>` : ""}
      </div>
    </li>`;
}

export const staffReviewsPage = {
  title: "Avis clients",
  access: STAFF_ACCESS,

  render: ({ query }) => {
    const current = query.get("statut") ?? "pending";
    return `
      ${renderStaffHero({ title: "Avis clients", intro: "Validez les avis pour les publier sur la page d'accueil, ou refusez-les." })}
      <section class="section container">
        <nav class="filter-tabs" aria-label="Filtrer les avis">
          ${FILTERS.map(([status, label]) => `
            <a class="filter-tab" href="#/gestion/avis${status ? `?statut=${status}` : "?statut="}" data-status="${status}"
              ${status === current ? 'aria-current="page"' : ""}>${label} <span data-count="${status}"></span></a>`).join("")}
        </nav>
        <div id="reviews-results">${renderStatus("Chargement des avis…")}</div>
      </section>`;
  },

  async mount(root, { query }) {
    const status = query.get("statut") ?? "pending";
    const results = root.querySelector("#reviews-results");

    const load = async () => {
      try {
        const { reviews, counts } = await api.get(`staff/reviews.php?status=${encodeURIComponent(status)}`);
        const total = counts.pending + counts.approved + counts.rejected;
        root.querySelectorAll("[data-count]").forEach((element) => {
          element.textContent = `(${element.dataset.count ? counts[element.dataset.count] : total})`;
        });
        results.innerHTML = reviews.length
          ? `<ul class="review-admin-list">${reviews.map(renderReview).join("")}</ul>`
          : renderStatus(status === "pending" ? "Aucun avis en attente : tout est à jour !" : "Aucun avis dans cette catégorie.");
      } catch (error) {
        results.innerHTML = renderStatus(error instanceof ApiError ? error.message : "Les avis n'ont pas pu être chargés.", { error: true });
      }
    };

    results.addEventListener("click", async (event) => {
      const button = event.target.closest("[data-decision]");
      if (!button) return;
      button.disabled = true;
      try {
        const result = await api.post("staff/reviews.php", { reviewId: Number(button.dataset.review), decision: button.dataset.decision });
        showToast(result.message);
        await load();
        root.querySelector("h1").focus();
      } catch (error) {
        button.disabled = false;
        showToast(error instanceof ApiError ? error.message : "La décision n'a pas pu être enregistrée.");
      }
    });

    await load();
  },
};
