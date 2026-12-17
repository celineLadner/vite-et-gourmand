/**
 * Vue détaillée d'un menu : galerie, composition, allergènes, conditions mises en évidence
 * et bouton de commande.
 */
import { api, ApiError } from "../api.js";
import { escapeHtml, formatPrice, renderStatus } from "../utils.js";

export const menuDetailPage = {
  title: "Détail du menu",

  render: () => `
    <div class="container menu-detail" id="menu-detail">
      <h1 class="visually-hidden">Détail du menu</h1>
      ${renderStatus("Chargement du menu…")}
    </div>`,

  async mount(root, { slug }) {
    const container = root.querySelector("#menu-detail");
    try {
      const { menu } = await api.get(`menus.php?slug=${encodeURIComponent(slug)}`);
      document.title = `${menu.title} | Vite & Gourmand`;
      container.innerHTML = renderMenu(menu);
      bindGallery(container);
      // Le vrai titre remplace le titre provisoire : on y replace le focus pour les lecteurs d'écran
      const heading = container.querySelector("h1");
      heading.setAttribute("tabindex", "-1");
      if (document.activeElement === document.body || document.activeElement?.closest("#menu-detail")) {
        heading.focus({ preventScroll: true });
      }
    } catch (error) {
      const notFound = error instanceof ApiError && error.status === 404;
      document.title = `${notFound ? "Menu introuvable" : "Erreur"} | Vite & Gourmand`;
      container.innerHTML = `
        <div class="not-found">
          <h1>${notFound ? "Ce menu n'existe pas ou n'est plus proposé." : "Le menu n'a pas pu être chargé."}</h1>
          <a class="button" href="#/menus">Voir tous les menus</a>
        </div>`;
    }
  },
};

function renderMenu(menu) {
  const discountFrom = menu.minPeople + 5;
  const soldOut = menu.stock === 0;

  return `
    <nav class="breadcrumb" aria-label="Fil d'Ariane">
      <ol>
        <li><a href="#/">Accueil</a></li>
        <li><a href="#/menus">Nos menus</a></li>
        <li aria-current="page">${escapeHtml(menu.title)}</li>
      </ol>
    </nav>

    <div class="menu-detail-top">
      ${renderGallery(menu.images)}

      <div class="menu-detail-info">
        <p class="tags"><span class="tag">${escapeHtml(menu.theme)}</span><span class="tag tag-light">${escapeHtml(menu.diet)}</span></p>
        <h1>${escapeHtml(menu.title)}</h1>
        <p class="lead">${escapeHtml(menu.description)}</p>

        <div class="price-box">
          <p class="price-main"><strong>${formatPrice(menu.price)}</strong> pour ${menu.minPeople} personnes minimum</p>
          <p>soit ${formatPrice(menu.pricePerPerson)} par personne · <strong>−10 %</strong> dès ${discountFrom} personnes</p>
          <p class="stock-badge${soldOut ? " is-empty" : ""}">
            ${soldOut ? "Épuisé pour le moment" : `Encore ${menu.stock} commande${menu.stock > 1 ? "s" : ""} possible${menu.stock > 1 ? "s" : ""}`}
          </p>
        </div>

        <section class="conditions" aria-labelledby="conditions-title">
          <h2 id="conditions-title"><span aria-hidden="true">⚠</span> À lire avant de commander</h2>
          <p><strong>Délai : commande au minimum ${menu.leadDays} jours avant la prestation.</strong></p>
          <p>${escapeHtml(menu.conditions)}</p>
        </section>

        ${soldOut
          ? '<p class="button is-disabled" aria-disabled="true">Commande indisponible</p>'
          : `<a class="button button-accent button-large" href="#/commande/${encodeURIComponent(menu.slug)}">Commander ce menu</a>
             <p class="field-help">Vous devrez vous connecter ou créer un compte pour finaliser la commande.</p>`}
      </div>
    </div>

    <section class="menu-composition" aria-labelledby="composition-title">
      <h2 id="composition-title">Composition du menu</h2>
      <p>Vos convives choisissent parmi les propositions de chaque catégorie.</p>
      <div class="grid grid-3">
        ${menu.courses.map(renderCourse).join("")}
      </div>
      <p class="field-help">Les allergènes indiqués suivent la réglementation européenne (14 allergènes majeurs). En cas d'allergie, signalez-la lors de votre commande.</p>
    </section>`;
}

function renderGallery(images) {
  if (!images.length) return '<div class="gallery"></div>';
  const [first] = images;
  return `
    <div class="gallery">
      <img class="gallery-main" src="${escapeHtml(first.url)}" alt="${escapeHtml(first.alt)}" width="900" height="600">
      ${images.length > 1 ? `
        <ul class="gallery-thumbs" aria-label="Autres photos du menu">
          ${images.map((image, index) => `
            <li>
              <button type="button" class="gallery-thumb" data-url="${escapeHtml(image.url)}" data-alt="${escapeHtml(image.alt)}"
                      aria-pressed="${index === 0}" aria-label="Afficher la photo ${index + 1} : ${escapeHtml(image.alt)}">
                <img src="${escapeHtml(image.url)}" alt="" width="120" height="80" loading="lazy">
              </button>
            </li>`).join("")}
        </ul>` : ""}
    </div>`;
}

function bindGallery(container) {
  const main = container.querySelector(".gallery-main");
  container.querySelectorAll(".gallery-thumb").forEach((button) => {
    button.addEventListener("click", () => {
      main.src = button.dataset.url;
      main.alt = button.dataset.alt;
      container.querySelectorAll(".gallery-thumb").forEach((other) => other.setAttribute("aria-pressed", String(other === button)));
    });
  });
}

function renderCourse(course) {
  return `
    <article class="card course">
      <h3>${escapeHtml(course.label)}</h3>
      <ul class="dish-list">
        ${course.dishes.map((dish) => `
          <li>
            <strong>${escapeHtml(dish.name)}</strong>
            ${dish.description ? `<span class="dish-description">${escapeHtml(dish.description)}</span>` : ""}
            <span class="allergens">
              ${dish.allergens.length
                ? `Allergènes : ${dish.allergens.map((allergen) => `<span class="allergen">${escapeHtml(allergen)}</span>`).join(" ")}`
                : "Aucun allergène majeur"}
            </span>
          </li>`).join("")}
      </ul>
    </article>`;
}
