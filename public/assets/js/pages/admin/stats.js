/**
 * Espace administrateur : statistiques calculées par la base NoSQL (MongoDB).
 * - nombre de commandes par menu, comparées dans un graphique en barres ;
 * - chiffre d'affaires par menu, filtrable par menu et par période (date de commande).
 *
 * Le graphique est dessiné en SVG (aucune bibliothèque externe, compatible avec la politique de sécurité du site).
 * Le tableau qui le suit donne les mêmes chiffres en texte : l'information ne dépend jamais du graphique seul.
 */
import { api, ApiError } from "../../api.js";
import { showFieldErrors, clearFieldErrors, showFormMessage } from "../../components/forms.js";
import { showToast } from "../../components/toast.js";
import { escapeHtml, formatPrice, renderStatus } from "../../utils.js";
import { renderStaffHero } from "../staff/common.js";

/** Couleur des barres : vert de la charte, éclairci pour se lire comme une couleur (contraste ≥ 3:1). */
const BAR_COLOR = "#2f8a4f";
const BAR_THICKNESS = 20;
const ROW_GAP = 18;
const SVG_NS = "http://www.w3.org/2000/svg";

const pad = (value) => String(value).padStart(2, "0");
const isoDate = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const shortDate = new Intl.DateTimeFormat("fr-FR", { day: "numeric", month: "long", year: "numeric" });
const formatDay = (iso) => shortDate.format(new Date(`${iso}T12:00:00`));
const plural = (count, word) => `${count} ${word}${count > 1 ? "s" : ""}`;

/** Raccourcis de période : [libellé, () => [début, fin]] (chaînes vides = sans limite). */
const PRESETS = {
  all: ["Depuis le début", () => ["", ""]],
  "30d": ["30 derniers jours", () => {
    const from = new Date();
    from.setDate(from.getDate() - 29);
    return [isoDate(from), isoDate(new Date())];
  }],
  year: ["Cette année", () => [`${new Date().getFullYear()}-01-01`, isoDate(new Date())]],
  lastYear: ["L'année dernière", () => {
    const year = new Date().getFullYear() - 1;
    return [`${year}-01-01`, `${year}-12-31`];
  }],
};

function periodLabel(filters) {
  if (filters.from && filters.to) return `du ${formatDay(filters.from)} au ${formatDay(filters.to)}`;
  if (filters.from) return `depuis le ${formatDay(filters.from)}`;
  if (filters.to) return `jusqu'au ${formatDay(filters.to)}`;
  return "depuis le début";
}

// --- Graphique ----------------------------------------------------------------

function svg(name, attributes = {}, text = "") {
  const element = document.createElementNS(SVG_NS, name);
  Object.entries(attributes).forEach(([key, value]) => element.setAttribute(key, value));
  if (text) element.textContent = text;
  return element;
}

/** Barre horizontale : extrémité des données arrondie (4 px), côté de la ligne de base droit. */
function barPath(x, y, width, height) {
  if (width <= 0) return "";
  const r = Math.min(4, width, height / 2);
  return `M${x},${y} H${x + width - r} Q${x + width},${y} ${x + width},${y + r} V${y + height - r} Q${x + width},${y + height} ${x + width - r},${y + height} H${x} Z`;
}

/**
 * Dessine le graphique « commandes par menu » à la largeur de son conteneur.
 * Sur écran étroit, le nom du menu passe au-dessus de sa barre.
 */
function drawChart(container, menus, tooltip) {
  container.replaceChildren();
  if (!menus.length) return;

  const width = Math.max(280, container.clientWidth);
  const stacked = width < 560;
  const labelWidth = stacked ? 0 : Math.min(240, Math.round(width * 0.34));
  const valueSpace = 44;
  const plotWidth = width - labelWidth - valueSpace - 8;
  const rowHeight = BAR_THICKNESS + ROW_GAP + (stacked ? 22 : 0);
  const height = menus.length * rowHeight + 8;
  const max = Math.max(1, ...menus.map((menu) => menu.orders));

  const chart = svg("svg", {
    width, height, viewBox: `0 0 ${width} ${height}`, role: "img",
    "aria-labelledby": "chart-title", "aria-describedby": "chart-summary", class: "bar-chart",
  });
  // Ligne de base, commune à toutes les barres
  chart.append(svg("line", { x1: labelWidth, x2: labelWidth, y1: 0, y2: height, class: "bar-chart-baseline" }));

  menus.forEach((menu, index) => {
    const top = index * rowHeight + (stacked ? 22 : 0) + 4;
    const barWidth = Math.round((menu.orders / max) * plotWidth);
    const row = svg("g", { class: "bar-chart-row" });

    row.append(svg("text", stacked
      ? { x: 0, y: top - 7, class: "bar-chart-label" }
      : { x: labelWidth - 10, y: top + BAR_THICKNESS / 2, "text-anchor": "end", "dominant-baseline": "central", class: "bar-chart-label" },
    stacked ? menu.menuTitle : truncate(menu.menuTitle, labelWidth)));
    if (barWidth > 0) {
      row.append(svg("path", { d: barPath(labelWidth, top, barWidth, BAR_THICKNESS), fill: BAR_COLOR }));
    }
    row.append(svg("text", {
      x: labelWidth + barWidth + 8, y: top + BAR_THICKNESS / 2, "dominant-baseline": "central", class: "bar-chart-value",
    }, String(menu.orders)));
    // Zone de survol plus grande que la barre (toute la ligne)
    const hit = svg("rect", { x: 0, y: top - (stacked ? 22 : ROW_GAP / 2), width, height: rowHeight, class: "bar-chart-hit" });
    hit.addEventListener("pointerenter", () => showTooltip(tooltip, container, menu, top));
    hit.addEventListener("pointerleave", () => { tooltip.hidden = true; });
    row.append(hit);
    chart.append(row);
  });

  container.append(chart);
}

/** Raccourcit un nom trop long pour la colonne des libellés (le nom complet reste dans le tableau). */
function truncate(text, width) {
  const maxChars = Math.floor(width / 7.4);
  return text.length > maxChars ? `${text.slice(0, maxChars - 1)}…` : text;
}

function showTooltip(tooltip, container, menu, top) {
  tooltip.innerHTML = `
    <strong>${escapeHtml(menu.menuTitle)}</strong>
    <span>${plural(menu.orders, "commande")}${menu.cancelled ? ` · ${plural(menu.cancelled, "annulée")}` : ""}</span>
    <span>Chiffre d'affaires : ${formatPrice(menu.menuRevenue)}</span>`;
  tooltip.hidden = false;
  tooltip.style.top = `${top + BAR_THICKNESS + 6}px`;
  tooltip.style.left = `${Math.min(container.clientWidth - tooltip.offsetWidth, container.clientWidth * 0.34)}px`;
}

// --- Tableau et chiffres clés -----------------------------------------------

function renderKeyFigures(totals) {
  return `
    <dl class="stat-tiles">
      <div class="stat-tile"><dt>Commandes</dt><dd>${totals.orders}</dd>
        <p class="table-muted">hors ${plural(totals.cancelled, "commande annulée")}</p></div>
      <div class="stat-tile"><dt>Chiffre d'affaires des menus</dt><dd>${formatPrice(totals.menuRevenue)}</dd>
        <p class="table-muted">après remises, hors livraison</p></div>
      <div class="stat-tile"><dt>Total encaissé</dt><dd>${formatPrice(totals.total)}</dd>
        <p class="table-muted">dont ${formatPrice(totals.deliveryFees)} de livraison</p></div>
    </dl>`;
}

function renderTable(menus, totals) {
  return `
    <div class="table-wrapper" role="region" aria-labelledby="revenue-title" tabindex="0">
      <table class="data-table">
        <caption class="visually-hidden">Commandes et chiffre d'affaires par menu (commandes annulées exclues des montants)</caption>
        <thead><tr>
          <th scope="col">Menu</th>
          <th scope="col" class="table-number">Commandes</th>
          <th scope="col" class="table-number">Annulées</th>
          <th scope="col" class="table-number">Personnes servies</th>
          <th scope="col" class="table-number">CA des menus</th>
          <th scope="col" class="table-number">Livraison</th>
          <th scope="col" class="table-number">Total encaissé</th>
        </tr></thead>
        <tbody>
          ${menus.map((menu) => `
            <tr>
              <th scope="row">${escapeHtml(menu.menuTitle)}</th>
              <td class="table-number">${menu.orders}</td>
              <td class="table-number">${menu.cancelled}</td>
              <td class="table-number">${menu.people}</td>
              <td class="table-number">${formatPrice(menu.menuRevenue)}</td>
              <td class="table-number">${formatPrice(menu.deliveryFees)}</td>
              <td class="table-number">${formatPrice(menu.total)}</td>
            </tr>`).join("")}
        </tbody>
        ${menus.length > 1 ? `
          <tfoot><tr>
            <th scope="row">Total</th>
            <td class="table-number">${totals.orders}</td>
            <td class="table-number">${totals.cancelled}</td>
            <td class="table-number">${menus.reduce((sum, menu) => sum + menu.people, 0)}</td>
            <td class="table-number">${formatPrice(totals.menuRevenue)}</td>
            <td class="table-number">${formatPrice(totals.deliveryFees)}</td>
            <td class="table-number">${formatPrice(totals.total)}</td>
          </tr></tfoot>` : ""}
      </table>
    </div>`;
}

// --- Page ---------------------------------------------------------------------

export const adminStatsPage = {
  title: "Statistiques",
  access: ["admin"],

  render: () => `
    ${renderStaffHero({ title: "Statistiques", intro: "Commandes et chiffre d'affaires par menu, calculés à partir de la base de statistiques (MongoDB)." })}
    <section class="section container">
      <form class="staff-filters stats-filters" id="stats-filters" novalidate aria-label="Filtrer les statistiques">
        <div class="field">
          <label for="field-menuId">Menu</label>
          <select id="field-menuId" name="menuId" aria-describedby="field-menuId-error">
            <option value="">Tous les menus</option>
          </select>
          <p class="field-error" id="field-menuId-error"></p>
        </div>
        <div class="field">
          <label for="field-preset">Période</label>
          <select id="field-preset" name="preset">
            ${Object.entries(PRESETS).map(([key, [label]]) => `<option value="${key}">${label}</option>`).join("")}
            <option value="custom">Dates choisies</option>
          </select>
        </div>
        <div class="field">
          <label for="field-from">Du</label>
          <input id="field-from" name="from" type="date" aria-describedby="field-from-error">
          <p class="field-error" id="field-from-error"></p>
        </div>
        <div class="field">
          <label for="field-to">Au</label>
          <input id="field-to" name="to" type="date" aria-describedby="field-to-error">
          <p class="field-error" id="field-to-error"></p>
        </div>
      </form>
      <div id="stats-message"></div>
      <p class="results-count" id="stats-period" role="status" aria-live="polite"></p>
      <div id="stats-results">${renderStatus("Chargement des statistiques…")}</div>

      <div class="stats-sync">
        <p class="field-help">Les commandes sont recopiées dans la base de statistiques à chaque changement.
          En cas d'écart (service interrompu), relancez une copie complète.</p>
        <button class="button button-small button-outline" type="button" id="stats-sync">Resynchroniser les statistiques</button>
      </div>
    </section>`,

  async mount(root) {
    const form = root.querySelector("#stats-filters");
    const results = root.querySelector("#stats-results");
    const period = root.querySelector("#stats-period");
    const message = root.querySelector("#stats-message");
    const { menuId, preset, from, to } = form.elements;
    let requestId = 0;
    let lastMenus = [];

    const load = async () => {
      clearFieldErrors(form);
      showFormMessage(message, "");
      const params = new URLSearchParams({ from: from.value, to: to.value, menuId: menuId.value });
      const id = ++requestId;
      try {
        const data = await api.get(`admin/stats.php?${params}`);
        if (id !== requestId) return; // un filtre plus récent a pris le relais

        // Liste des menus du filtre (menus déjà commandés), en conservant le choix courant
        const selected = menuId.value;
        menuId.innerHTML = `<option value="">Tous les menus</option>` + data.menuOptions.map((menu) =>
          `<option value="${menu.id}"${String(menu.id) === selected ? " selected" : ""}>${escapeHtml(menu.title)}</option>`).join("");

        const menuName = data.menuOptions.find((menu) => String(menu.id) === selected)?.title;
        period.textContent = `${menuName ? `${menuName}, ` : ""}${periodLabel(data.filters)} : ${plural(data.totals.orders, "commande")}`;
        lastMenus = data.menus;

        if (!data.menus.length) {
          results.innerHTML = renderStatus("Aucune commande sur cette période.");
          return;
        }
        results.innerHTML = `
          ${renderKeyFigures(data.totals)}
          <section class="card stats-section" aria-labelledby="chart-title">
            <h2 id="chart-title">Nombre de commandes par menu</h2>
            <p class="field-help" id="chart-summary">Commandes passées ${escapeHtml(periodLabel(data.filters))}, hors commandes annulées.
              Le détail chiffré figure dans le tableau ci-dessous.</p>
            <div class="chart-area">
              <div id="chart"></div>
              <div class="chart-tooltip" id="chart-tooltip" hidden></div>
            </div>
          </section>
          <section class="stats-section" aria-labelledby="revenue-title">
            <h2 id="revenue-title">Chiffre d'affaires par menu</h2>
            ${renderTable(data.menus, data.totals)}
          </section>`;
        drawChart(results.querySelector("#chart"), data.menus, results.querySelector("#chart-tooltip"));
      } catch (error) {
        if (id !== requestId) return;
        if (error instanceof ApiError && error.status === 422 && showFieldErrors(form, error.details.errors)) {
          period.textContent = "";
          return;
        }
        period.textContent = "";
        results.innerHTML = renderStatus(error instanceof ApiError ? error.message : "Les statistiques n'ont pas pu être chargées.", { error: true });
      }
    };

    // Un raccourci remplit les dates ; une date modifiée à la main passe en « Dates choisies »
    preset.addEventListener("change", () => {
      if (preset.value === "custom") {
        from.focus();
        return;
      }
      [from.value, to.value] = PRESETS[preset.value][1]();
      load();
    });
    [from, to].forEach((input) => input.addEventListener("change", () => {
      preset.value = "custom";
      load();
    }));
    menuId.addEventListener("change", load);
    form.addEventListener("submit", (event) => { event.preventDefault(); load(); });

    // Le graphique est redessiné à la nouvelle largeur (rotation d'écran, fenêtre redimensionnée)
    let resizeTimer = null;
    const onResize = () => {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(() => {
        const chart = root.querySelector("#chart");
        if (!chart?.isConnected) {
          window.removeEventListener("resize", onResize);
          return;
        }
        drawChart(chart, lastMenus, root.querySelector("#chart-tooltip"));
      }, 150);
    };
    window.addEventListener("resize", onResize);

    root.querySelector("#stats-sync").addEventListener("click", async (event) => {
      const button = event.currentTarget;
      button.disabled = true;
      try {
        const result = await api.post("admin/stats.php", {});
        showToast(result.message);
        await load();
      } catch (error) {
        showToast(error instanceof ApiError ? error.message : "La resynchronisation a échoué.");
      } finally {
        button.disabled = false;
      }
    });

    await load();
  },
};
