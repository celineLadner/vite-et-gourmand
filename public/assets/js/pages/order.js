/**
 * Commande d'un menu (client connecté).
 *
 * Étapes demandées par le cahier des charges :
 *  1. coordonnées du client (préremplies depuis le compte) ;
 *  2. adresse, date, heure et lieu de la prestation ;
 *  3. menu choisi (présélectionné quand on vient d'une fiche menu) ;
 *  4. nombre de personnes, avec le prix mis à jour en direct.
 * Le détail du prix (menu, remise, livraison) est visible avant validation.
 * Le serveur recalcule tout : les montants affichés ici ne servent qu'à informer le client.
 */
import { api, ApiError } from "../api.js";
import { currentUser } from "../session.js";
import { renderField, formValues, showFieldErrors, clearFieldErrors, showFormMessage, whileSubmitting } from "../components/forms.js";
import { escapeHtml, formatPrice, renderStatus } from "../utils.js";

/** Règles de prix identiques à src/Order/PriceCalculator.php (calcul en centimes). */
const DISCOUNT_RATE = 0.10;
const DISCOUNT_EXTRA_PEOPLE = 5;
const DELIVERY_BASE_CENTS = 500;
const DELIVERY_PER_KM_CENTS = 59;
const EARLIEST_TIME = "08:00";
const LATEST_TIME = "21:00";

function computePrice(menu, people, delivery) {
  const perPersonCents = Math.round((menu.price * 100) / menu.minPeople);
  const menuCents = perPersonCents * people;
  const threshold = menu.minPeople + DISCOUNT_EXTRA_PEOPLE;
  const discountCents = people >= threshold ? Math.round(menuCents * DISCOUNT_RATE) : 0;
  const deliveryCents = delivery ? Math.round(delivery.deliveryFee * 100) : 0;
  return {
    perPerson: perPersonCents / 100,
    menuPrice: menuCents / 100,
    discount: discountCents / 100,
    threshold,
    deliveryFee: deliveryCents / 100,
    total: (menuCents - discountCents + deliveryCents) / 100,
  };
}

/** Date locale au format AAAA-MM-JJ (valeur attendue par <input type="date">). */
function isoDate(date) {
  const pad = (value) => String(value).padStart(2, "0");
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

function earliestDate(leadDays) {
  const date = new Date();
  date.setDate(date.getDate() + Math.max(1, leadDays));
  return isoDate(date);
}

const longDate = new Intl.DateTimeFormat("fr-FR", { weekday: "long", day: "numeric", month: "long", year: "numeric" });

function formatKm(km) {
  return `${new Intl.NumberFormat("fr-FR", { maximumFractionDigits: 1 }).format(km)} km`;
}

export const orderPage = {
  title: "Commander",
  access: ["user"],

  render: () => {
    const user = currentUser();

    return `
      <section class="page-hero page-hero-compact">
        <div class="container">
          <nav class="breadcrumb" aria-label="Fil d'Ariane">
            <ol>
              <li><a href="#/menus">Nos menus</a></li>
              <li aria-current="page">Commande</li>
            </ol>
          </nav>
          <h1>Commander un menu</h1>
          <p>Renseignez votre prestation : le prix se met à jour au fur et à mesure.</p>
        </div>
      </section>

      <section class="section container" id="order-root">
        <div id="order-message"></div>
        <form id="order-form" class="order-layout" novalidate>
          <div class="order-steps">
            <p class="field-help">Tous les champs marqués d'un astérisque (<span aria-hidden="true">*</span><span class="visually-hidden">étoile</span>) sont obligatoires.</p>

            <fieldset class="order-step">
              <legend><span class="step-number" aria-hidden="true">1</span> Vos coordonnées</legend>
              <div class="field-row">
                ${renderField("lastName", "Nom", { autocomplete: "family-name", maxlength: 100, value: user.lastName })}
                ${renderField("firstName", "Prénom", { autocomplete: "given-name", maxlength: 100, value: user.firstName })}
              </div>
              <div class="field-row">
                ${renderField("email", "Adresse e-mail", { type: "email", autocomplete: "email", maxlength: 254, value: user.email })}
                ${renderField("phone", "Téléphone portable (GSM)", { type: "tel", autocomplete: "tel", inputmode: "tel", maxlength: 20, value: user.phone })}
              </div>
            </fieldset>

            <fieldset class="order-step">
              <legend><span class="step-number" aria-hidden="true">2</span> La prestation</legend>
              ${renderField("deliveryAddress", "Adresse de livraison (numéro et voie)", { autocomplete: "street-address", maxlength: 255, value: user.address })}
              <div class="field-row field-row-postal">
                ${renderField("deliveryPostalCode", "Code postal", { autocomplete: "postal-code", inputmode: "numeric", maxlength: 5, value: user.postalCode })}
                ${renderField("deliveryCity", "Ville", { autocomplete: "address-level2", maxlength: 100, value: user.city })}
              </div>
              <p class="field-help order-delivery-help">Livraison offerte à Bordeaux. Ailleurs : 5 € + 0,59 € par kilomètre parcouru depuis nos cuisines.</p>
              <div class="field-row">
                ${renderField("deliveryDate", "Date de la prestation", { type: "date", help: "Selon le délai du menu choisi" })}
                ${renderField("deliveryTime", "Heure de livraison souhaitée", { type: "time", help: "Entre 8 h et 21 h" })}
              </div>
              <div class="field">
                <label for="field-notes">Précisions sur le lieu</label>
                <p class="field-help" id="field-notes-help">Étage, code d'accès, nom de la salle, contact sur place… (facultatif)</p>
                <textarea id="field-notes" name="notes" rows="3" maxlength="1000" aria-describedby="field-notes-help field-notes-error"></textarea>
                <p class="field-error" id="field-notes-error"></p>
              </div>
            </fieldset>

            <fieldset class="order-step">
              <legend><span class="step-number" aria-hidden="true">3</span> Votre menu</legend>
              <div class="field">
                <label for="field-menuId">Menu <span class="required" aria-hidden="true">*</span></label>
                <select id="field-menuId" name="menuId" required aria-describedby="field-menuId-error">
                  <option value="">Chargement des menus…</option>
                </select>
                <p class="field-error" id="field-menuId-error"></p>
              </div>
              <div id="menu-conditions" aria-live="polite"></div>
            </fieldset>

            <fieldset class="order-step">
              <legend><span class="step-number" aria-hidden="true">4</span> Nombre de personnes</legend>
              ${renderField("peopleCount", "Nombre de personnes", { type: "number", inputmode: "numeric", help: "Choisissez d'abord un menu." })}
            </fieldset>
          </div>

          <aside class="order-summary" aria-labelledby="summary-title">
            <h2 id="summary-title">Récapitulatif</h2>
            <div id="order-summary-content">${renderStatus("Choisissez un menu pour voir le prix.")}</div>
            <div class="field field-checkbox">
              <input id="field-acceptTerms" name="acceptTerms" type="checkbox" required aria-describedby="field-acceptTerms-error">
              <label for="field-acceptTerms">J'ai lu les conditions du menu et j'accepte les <a href="#/cgv" target="_blank" rel="noopener">conditions générales de vente</a> <span class="required" aria-hidden="true">*</span></label>
              <p class="field-error" id="field-acceptTerms-error"></p>
            </div>
            <button class="button button-accent button-large order-submit" type="submit">Valider ma commande</button>
            <p class="field-help">Vous pourrez modifier ou annuler votre commande depuis votre espace tant qu'elle n'a pas été acceptée par notre équipe.</p>
          </aside>
        </form>
      </section>`;
  },

  async mount(root, { slug }) {
    const form = root.querySelector("#order-form");
    const message = root.querySelector("#order-message");
    const summary = root.querySelector("#order-summary-content");
    const conditions = root.querySelector("#menu-conditions");
    const select = form.elements.menuId;
    const people = form.elements.peopleCount;
    const date = form.elements.deliveryDate;
    const time = form.elements.deliveryTime;

    time.min = EARLIEST_TIME;
    time.max = LATEST_TIME;
    time.step = 900;

    const state = {
      menus: [],
      details: new Map(),  // slug → détail (délai, conditions)
      menu: null,
      delivery: null,      // { location, deliveryFee } renvoyé par le serveur
      deliveryStatus: "idle", // idle | loading | ok | error
      deliveryError: "",
    };

    // --- Récapitulatif du prix ---------------------------------------------
    const renderSummary = () => {
      const menu = state.menu;
      if (!menu) {
        summary.innerHTML = renderStatus("Choisissez un menu pour voir le prix.");
        return;
      }
      const count = Number.parseInt(people.value, 10);
      const validCount = Number.isInteger(count) && count >= menu.minPeople;
      const price = computePrice(menu, validCount ? count : menu.minPeople, state.deliveryStatus === "ok" ? state.delivery : null);

      let deliveryLine;
      if (state.deliveryStatus === "loading") deliveryLine = "Calcul en cours…";
      else if (state.deliveryStatus === "error") deliveryLine = "À vérifier";
      else if (state.deliveryStatus !== "ok") deliveryLine = "Renseignez l'adresse";
      else if (state.delivery.location.inBordeaux) deliveryLine = "Offerte (Bordeaux)";
      else deliveryLine = `${formatPrice(price.deliveryFee)} <small>(${formatKm(state.delivery.location.distanceKm)})</small>`;

      const remaining = price.threshold - (validCount ? count : menu.minPeople);

      summary.innerHTML = `
        <p class="summary-menu"><strong>${escapeHtml(menu.title)}</strong><br>
          ${formatPrice(price.perPerson)} par personne</p>
        <dl class="summary-lines">
          <div><dt>Menu pour ${validCount ? count : menu.minPeople} personnes</dt><dd>${formatPrice(price.menuPrice)}</dd></div>
          ${price.discount > 0 ? `<div class="summary-discount"><dt>Remise de 10 %</dt><dd>− ${formatPrice(price.discount)}</dd></div>` : ""}
          <div><dt>Livraison</dt><dd>${deliveryLine}</dd></div>
          <div class="summary-total"><dt>Total</dt><dd>${formatPrice(price.total)}</dd></div>
        </dl>
        ${state.deliveryStatus === "error" ? `<p class="summary-warning">${escapeHtml(state.deliveryError)}</p>` : ""}
        ${state.deliveryStatus === "ok" && !state.delivery.location.inBordeaux ? `<p class="field-help">Livraison : 5 € + 0,59 € × ${formatKm(state.delivery.location.distanceKm)}.</p>` : ""}
        ${price.discount === 0 && remaining > 0 && remaining <= DISCOUNT_EXTRA_PEOPLE
          ? `<p class="summary-tip">Plus que ${remaining} personne${remaining > 1 ? "s" : ""} pour bénéficier de 10 % de remise.</p>`
          : ""}
        ${!validCount && people.value !== "" ? `<p class="summary-warning">Minimum ${menu.minPeople} personnes pour ce menu.</p>` : ""}`;
    };

    // --- Choix du menu -----------------------------------------------------
    const selectMenu = async (menuId) => {
      state.menu = state.menus.find((menu) => String(menu.id) === String(menuId)) ?? null;
      if (!state.menu) {
        conditions.innerHTML = "";
        people.removeAttribute("min");
        renderSummary();
        return;
      }

      people.min = state.menu.minPeople;
      if (!people.value || Number(people.value) < state.menu.minPeople) {
        people.value = state.menu.minPeople;
      }
      form.querySelector("#field-peopleCount-help").textContent =
        `Minimum ${state.menu.minPeople} personnes. Remise de 10 % dès ${state.menu.minPeople + DISCOUNT_EXTRA_PEOPLE} personnes.`;
      renderSummary();

      try {
        if (!state.details.has(state.menu.slug)) {
          const { menu } = await api.get(`menus.php?slug=${encodeURIComponent(state.menu.slug)}`);
          state.details.set(state.menu.slug, menu);
        }
        const detail = state.details.get(state.menu.slug);
        const minDate = earliestDate(detail.leadDays);
        date.min = minDate;
        if (!date.value || date.value < minDate) date.value = "";
        form.querySelector("#field-deliveryDate-help").textContent =
          `À partir du ${longDate.format(new Date(`${minDate}T12:00:00`))}`;

        conditions.innerHTML = `
          <section class="conditions" aria-labelledby="order-conditions-title">
            <h3 id="order-conditions-title"><span aria-hidden="true">⚠</span> Conditions de ce menu</h3>
            <p><strong>Délai : commande au minimum ${detail.leadDays} jours avant la prestation,
              soit une livraison à partir du ${longDate.format(new Date(`${minDate}T12:00:00`))}.</strong></p>
            <p>${escapeHtml(detail.conditions)}</p>
          </section>`;
      } catch {
        conditions.innerHTML = renderStatus("Les conditions de ce menu n'ont pas pu être chargées.", { error: true });
      }
    };

    // --- Frais de livraison (calculés par le serveur à partir de l'adresse) ---
    let quoteTimer = null;
    let quoteRequest = 0;
    const requestDeliveryQuote = () => {
      clearTimeout(quoteTimer);
      const { deliveryAddress, deliveryPostalCode, deliveryCity } = formValues(form);
      if (!deliveryAddress.trim() || !/^\d{5}$/.test(deliveryPostalCode.trim()) || !deliveryCity.trim()) {
        state.deliveryStatus = "idle";
        renderSummary();
        return;
      }

      state.deliveryStatus = "loading";
      renderSummary();
      quoteTimer = setTimeout(async () => {
        const requestId = ++quoteRequest;
        try {
          const quote = await api.post("orders/delivery-quote.php", { deliveryAddress, deliveryPostalCode, deliveryCity });
          if (requestId !== quoteRequest) return; // une saisie plus récente a pris le relais
          state.delivery = quote;
          state.deliveryStatus = "ok";
          form.elements.deliveryAddress.removeAttribute("aria-invalid");
          form.querySelector("#field-deliveryAddress-error").textContent = "";
        } catch (error) {
          if (requestId !== quoteRequest) return;
          state.deliveryStatus = "error";
          const fieldError = error instanceof ApiError && error.status === 422 ? Object.values(error.details.errors ?? {})[0] : null;
          state.deliveryError = fieldError ?? (error instanceof ApiError ? error.message : "Les frais de livraison n'ont pas pu être calculés.");
          if (fieldError) {
            form.elements.deliveryAddress.setAttribute("aria-invalid", "true");
            form.querySelector("#field-deliveryAddress-error").textContent = fieldError;
          }
        }
        renderSummary();
      }, 600);
    };

    ["deliveryAddress", "deliveryPostalCode", "deliveryCity"].forEach((name) => {
      form.elements[name].addEventListener("input", requestDeliveryQuote);
    });
    select.addEventListener("change", () => selectMenu(select.value));
    people.addEventListener("input", renderSummary);

    // --- Chargement des menus ---------------------------------------------
    try {
      const { menus } = await api.get("menus.php");
      state.menus = menus;
      select.innerHTML = `<option value="">Choisissez un menu</option>` + menus.map((menu) => `
        <option value="${menu.id}" ${menu.stock <= 0 ? "disabled" : ""}>
          ${escapeHtml(menu.title)} : ${formatPrice(menu.price)} pour ${menu.minPeople} personnes${menu.stock <= 0 ? " (épuisé)" : ""}
        </option>`).join("");

      const preselected = menus.find((menu) => menu.slug === slug && menu.stock > 0);
      if (preselected) {
        select.value = String(preselected.id);
        await selectMenu(preselected.id);
      } else if (slug) {
        showFormMessage(message, "Ce menu n'est plus disponible à la commande. Choisissez-en un autre ci-dessous.");
      }
    } catch {
      select.innerHTML = `<option value="">Menus indisponibles</option>`;
      showFormMessage(message, "Les menus n'ont pas pu être chargés. Merci de réessayer plus tard.");
    }
    requestDeliveryQuote();

    // --- Validation et envoi ---------------------------------------------
    const validate = (values) => {
      const errors = {};
      const required = {
        lastName: "Le nom est obligatoire.",
        firstName: "Le prénom est obligatoire.",
        email: "L'adresse e-mail est obligatoire.",
        phone: "Le numéro de téléphone est obligatoire.",
        deliveryAddress: "L'adresse de livraison est obligatoire.",
        deliveryPostalCode: "Le code postal est obligatoire.",
        deliveryCity: "La ville est obligatoire.",
        deliveryDate: "Choisissez la date de la prestation.",
        deliveryTime: "Indiquez l'heure de livraison souhaitée.",
        menuId: "Choisissez un menu.",
      };
      for (const [name, text] of Object.entries(required)) {
        if (!String(values[name] ?? "").trim()) errors[name] = text;
      }
      if (!errors.deliveryDate && date.min && values.deliveryDate < date.min) {
        errors.deliveryDate = `Ce menu doit être commandé plus tôt : livraison possible à partir du ${longDate.format(new Date(`${date.min}T12:00:00`))}.`;
      }
      if (!errors.deliveryTime && (values.deliveryTime < EARLIEST_TIME || values.deliveryTime > LATEST_TIME)) {
        errors.deliveryTime = "Nous livrons entre 8 h et 21 h.";
      }
      const count = Number(values.peopleCount);
      if (state.menu && (!Number.isInteger(count) || count < state.menu.minPeople)) {
        errors.peopleCount = `Ce menu se commande pour ${state.menu.minPeople} personnes minimum.`;
      }
      if (!form.elements.acceptTerms.checked) {
        errors.acceptTerms = "Merci de confirmer avoir lu les conditions du menu et les conditions générales de vente.";
      }
      return errors;
    };

    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      showFormMessage(message, "");
      clearFieldErrors(form);
      const values = formValues(form);
      if (showFieldErrors(form, validate(values))) return;

      const { acceptTerms, ...payload } = values;
      payload.menuId = Number(payload.menuId);
      payload.peopleCount = Number(payload.peopleCount);

      try {
        const { order } = await whileSubmitting(form, () => api.post("orders/create.php", payload));
        showConfirmation(root, order, values.email);
      } catch (error) {
        if (error instanceof ApiError && error.status === 422 && showFieldErrors(form, error.details.errors)) return;
        showFormMessage(message, error instanceof ApiError ? error.message : "La commande n'a pas pu être enregistrée. Merci de réessayer.");
        message.scrollIntoView({ block: "center" });
      }
    });
  },
};

/** Remplace le formulaire par la confirmation, et y place le focus (lecteurs d'écran). */
function showConfirmation(root, order, email) {
  const container = root.querySelector("#order-root");
  container.innerHTML = `
    <div class="order-confirmation" role="status">
      <span class="confirmation-icon" aria-hidden="true">✓</span>
      <h2 tabindex="-1">Merci, votre commande est enregistrée !</h2>
      <p>Numéro de commande : <strong>${escapeHtml(order.orderNumber)}</strong></p>
      <p>Montant total : <strong>${formatPrice(order.total)}</strong></p>
      <p>Un e-mail de confirmation vient de vous être envoyé à <strong>${escapeHtml(email)}</strong>.
        Notre équipe va valider votre commande très prochainement.</p>
      <p class="confirmation-actions">
        <a class="button" href="#/mon-espace">Aller dans mon espace</a>
        <a class="button button-outline" href="#/menus">Retour aux menus</a>
      </p>
    </div>`;
  root.querySelector(".page-hero p").textContent = "Votre commande a bien été transmise à notre équipe.";
  window.scrollTo(0, 0);
  container.querySelector("h2").focus();
}
