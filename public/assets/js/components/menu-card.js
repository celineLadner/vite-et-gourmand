/**
 * Carte d'un menu dans la vue globale : titre, description, nombre minimum de personnes,
 * prix associé et bouton vers le détail.
 */
import { escapeHtml, formatPrice } from "../utils.js";

export function renderMenuCard(menu) {
  const detailUrl = `#/menu/${encodeURIComponent(menu.slug)}`;
  const image = menu.image
    ? `<img src="${escapeHtml(menu.image.url)}" alt="" width="900" height="600" loading="lazy">`
    : "";

  return `
    <article class="menu-card">
      <div class="menu-card-image">
        ${image}
        <span class="tag">${escapeHtml(menu.theme)}</span>
      </div>
      <div class="menu-card-body">
        <p class="eyebrow">${escapeHtml(menu.diet)}</p>
        <h3 class="menu-card-title">${escapeHtml(menu.title)}</h3>
        <p>${escapeHtml(menu.description)}</p>
        <dl class="menu-card-meta">
          <div><dt>Minimum</dt><dd>${menu.minPeople} personnes</dd></div>
          <div><dt>Prix</dt><dd class="menu-card-price">${formatPrice(menu.price)}</dd></div>
        </dl>
        ${menu.stock === 0 ? '<p class="stock-badge is-empty">Épuisé pour le moment</p>' : ""}
        <a class="button button-outline" href="${detailUrl}">
          Voir le détail<span class="visually-hidden"> du menu ${escapeHtml(menu.title)}</span>
        </a>
      </div>
    </article>`;
}
