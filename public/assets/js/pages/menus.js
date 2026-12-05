/**
 * Vue globale des menus avec filtres dynamiques (sans rechargement de page).
 */
import { api, ApiError } from "../api.js";
import { renderMenuCard } from "../components/menu-card.js";
import { escapeHtml, renderStatus } from "../utils.js";

// Filtres conservés pendant la navigation (retour depuis une fiche détaillée)
let savedFilters = {};
let optionsCache = null;

const FIELDS = ["minPrice", "maxPrice", "theme", "diet", "people"];

export const menusPage = {
  title: "Nos menus",

  render: () => `
    <section class="page-hero">
      <div class="container">
        <span class="eyebrow">À votre table</span>
        <h1>Nos menus</h1>
        <p>Des menus pour chaque occasion, préparés avec des produits frais et de saison. Affinez votre recherche selon votre budget, vos envies et le nombre de vos invités.</p>
      </div>
    </section>

    <div class="container catalog">
      <form class="card catalog-filters" id="menu-filters" novalidate aria-labelledby="filters-title">
        <h2 id="filters-title" class="filters-title">Filtrer les menus</h2>

        <fieldset>
          <legend>Prix du menu</legend>
          <div class="field-row">
            <div class="field">
              <label for="filter-min-price">Minimum (€)</label>
              <input id="filter-min-price" name="minPrice" type="number" min="0" step="1" inputmode="numeric">
            </div>
            <div class="field">
              <label for="filter-max-price">Maximum (€)</label>
              <input id="filter-max-price" name="maxPrice" type="number" min="0" step="1" inputmode="numeric">
            </div>
          </div>
          <p class="field-error" id="price-error" aria-live="polite"></p>
        </fieldset>

        <div class="field">
          <label for="filter-theme">Thème</label>
          <select id="filter-theme" name="theme"><option value="">Tous les thèmes</option></select>
        </div>

        <div class="field">
          <label for="filter-diet">Régime</label>
          <select id="filter-diet" name="diet"><option value="">Tous les régimes</option></select>
        </div>

        <div class="field">
          <label for="filter-people">Nombre de convives</label>
          <input id="filter-people" name="people" type="number" min="1" max="1000" step="1" inputmode="numeric" aria-describedby="people-help">
          <p class="field-help" id="people-help">Affiche les menus commandables pour ce nombre de personnes.</p>
        </div>

        <button class="button button-outline" type="reset">Réinitialiser les filtres</button>
      </form>

      <section aria-labelledby="results-title">
        <h2 id="results-title" class="visually-hidden">Résultats</h2>
        <p class="results-count" id="results-count" role="status" aria-live="polite"></p>
        <div class="menu-grid" id="menu-results">${renderStatus("Chargement des menus…")}</div>
      </section>
    </div>`,

  async mount(root) {
    const form = root.querySelector("#menu-filters");
    const results = root.querySelector("#menu-results");
    const count = root.querySelector("#results-count");
    const priceError = root.querySelector("#price-error");
    let controller = null;
    let timer = null;

    await fillOptions(form);
    FIELDS.forEach((name) => { form.elements[name].value = savedFilters[name] ?? ""; });

    const readFilters = () => Object.fromEntries(
      FIELDS.map((name) => [name, form.elements[name].value.trim()]).filter(([, value]) => value !== "")
    );

    async function refresh() {
      const filters = readFilters();

      // Contrôle immédiat côté client (le serveur valide aussi)
      const min = Number(filters.minPrice);
      const max = Number(filters.maxPrice);
      const invalidRange = filters.minPrice && filters.maxPrice && min > max;
      priceError.textContent = invalidRange ? "Le minimum doit être inférieur ou égal au maximum." : "";
      form.elements.minPrice.setAttribute("aria-invalid", String(Boolean(invalidRange)));
      if (invalidRange) return;

      savedFilters = filters;

      // Annule la requête précédente : seule la dernière saisie est affichée
      controller?.abort();
      controller = new AbortController();

      try {
        const query = new URLSearchParams(filters).toString();
        const { menus } = await api.get(`menus.php${query ? `?${query}` : ""}`, { signal: controller.signal });
        results.innerHTML = menus.length
          ? menus.map(renderMenuCard).join("")
          : renderStatus("Aucun menu ne correspond à ces critères. Essayez d'élargir votre recherche.");
        count.textContent = `${menus.length} menu${menus.length > 1 ? "s" : ""} trouvé${menus.length > 1 ? "s" : ""}`;
      } catch (error) {
        if (error.name === "AbortError") return;
        const message = error instanceof ApiError && error.status === 422
          ? "Certains filtres sont invalides."
          : "Les menus n'ont pas pu être chargés. Merci de réessayer.";
        results.innerHTML = renderStatus(message, { error: true });
        count.textContent = "";
      }
    }

    // Mise à jour dynamique à chaque modification (avec un court délai pendant la frappe)
    form.addEventListener("input", () => {
      clearTimeout(timer);
      timer = setTimeout(refresh, 300);
    });
    form.addEventListener("change", refresh);
    form.addEventListener("submit", (event) => {
      event.preventDefault();
      refresh();
    });
    form.addEventListener("reset", () => setTimeout(refresh));

    refresh();
  },
};

async function fillOptions(form) {
  try {
    optionsCache ??= await api.get("menus.php?options=1");
    const toOptions = (items) => items.map((item) => `<option value="${item.id}">${escapeHtml(item.label)}</option>`).join("");
    form.elements.theme.insertAdjacentHTML("beforeend", toOptions(optionsCache.themes));
    form.elements.diet.insertAdjacentHTML("beforeend", toOptions(optionsCache.diets));
  } catch {
    // Les listes restent sur « Tous » : le catalogue reste consultable
  }
}
