/**
 * Commande d'un menu (client connecté) et modification d'une commande en attente.
 *
 * Étapes demandées par le cahier des charges :
 *  1. coordonnées du client (préremplies depuis le compte) ;
 *  2. adresse, date, heure et lieu de la prestation ;
 *  3. menu choisi (présélectionné quand on vient d'une fiche menu, non modifiable ensuite) ;
 *  4. nombre de personnes, avec le prix mis à jour en direct.
 * Le détail du prix (menu, remise, livraison) est visible avant validation.
 * Le serveur recalcule tout : les montants affichés ici ne servent qu'à informer le client.
 *
 * Le même formulaire sert à l'équipe pour modifier une commande après avoir contacté le client
 * (voir pages/staff/orders.js) : le délai du menu n'est alors pas imposé et le motif est demandé.
 */
import { api, ApiError } from "../api.js";
import { currentUser } from "../session.js";
import { navigate } from "../router.js";
import { renderField, formValues, showFieldErrors, clearFieldErrors, showFormMessage, whileSubmitting } from "../components/forms.js";
import { showToast } from "../components/toast.js";
import { renderContactFields, contactErrors } from "../components/staff-contact.js";
import { escapeHtml, formatPrice, renderStatus } from "../utils.js";

/** Règles de prix identiques à src/Order/PriceCalculator.php (calcul en centimes). */
const DISCOUNT_RATE = 0.10;
const DISCOUNT_EXTRA_PEOPLE = 5;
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
const formatLongDate = (iso) => longDate.format(new Date(`${iso}T12:00:00`));

function formatKm(km) {
  return `${new Intl.NumberFormat("fr-FR", { maximumFractionDigits: 1 }).format(km)} km`;
}

export function renderHero({ breadcrumb, title, intro }) {
  return `
    <section class="page-hero page-hero-compact">
      <div class="container">
        <nav class="breadcrumb" aria-label="Fil d'Ariane">
          <ol>
            ${breadcrumb.map(([label, href]) => `<li><a href="${href}">${escapeHtml(label)}</a></li>`).join("")}
            <li aria-current="page">${escapeHtml(title)}</li>
          </ol>
        </nav>
        <h1>${escapeHtml(title)}</h1>
        <p>${escapeHtml(intro)}</p>
      </div>
    </section>`;
}

/**
 * Formulaire de commande.
 * values : valeurs initiales des champs ; menu (modification) : menu imposé, non modifiable ;
 * staff : modification par l'équipe (coordonnées du client, prise de contact obligatoire).
 */
export function renderForm(values, { menu = null, staff = false } = {}) {
  const editing = menu !== null;

  return `
    <div id="order-message"></div>
    <form id="order-form" class="order-layout" novalidate>
      <div class="order-steps">
        <p class="field-help">Tous les champs marqués d'un astérisque (<span aria-hidden="true">*</span><span class="visually-hidden">étoile</span>) sont obligatoires.</p>

        <fieldset class="order-step">
          <legend><span class="step-number" aria-hidden="true">1</span> ${staff ? "Coordonnées du client" : "Vos coordonnées"}</legend>
          <div class="field-row">
            ${renderField("lastName", "Nom", { autocomplete: "family-name", maxlength: 100, value: values.lastName })}
            ${renderField("firstName", "Prénom", { autocomplete: "given-name", maxlength: 100, value: values.firstName })}
          </div>
          <div class="field-row">
            ${renderField("email", "Adresse e-mail", { type: "email", autocomplete: "email", maxlength: 254, value: values.email })}
            ${renderField("phone", "Téléphone portable (GSM)", { type: "tel", autocomplete: "tel", inputmode: "tel", maxlength: 20, value: values.phone })}
          </div>
        </fieldset>

        <fieldset class="order-step">
          <legend><span class="step-number" aria-hidden="true">2</span> La prestation</legend>
          ${renderField("deliveryAddress", "Adresse de livraison (numéro et voie)", { autocomplete: "street-address", maxlength: 255, value: values.deliveryAddress })}
          <div class="field-row field-row-postal">
            ${renderField("deliveryPostalCode", "Code postal", { autocomplete: "postal-code", inputmode: "numeric", maxlength: 5, value: values.deliveryPostalCode })}
            ${renderField("deliveryCity", "Ville", { autocomplete: "address-level2", maxlength: 100, value: values.deliveryCity })}
          </div>
          <p class="field-help order-delivery-help">Livraison offerte à Bordeaux. Ailleurs : 5 € + 0,59 € par kilomètre parcouru depuis nos cuisines.</p>
          <div class="field-row">
            ${renderField("deliveryDate", "Date de la prestation", { type: "date", help: "Selon le délai du menu choisi", value: values.deliveryDate })}
            ${renderField("deliveryTime", "Heure de livraison souhaitée", { type: "time", help: "Entre 8 h et 21 h", value: values.deliveryTime })}
          </div>
          <div class="field">
            <label for="field-notes">Précisions sur le lieu</label>
            <p class="field-help" id="field-notes-help">Étage, code d'accès, nom de la salle, contact sur place… (facultatif)</p>
            <textarea id="field-notes" name="notes" rows="3" maxlength="1000" aria-describedby="field-notes-help field-notes-error">${escapeHtml(values.notes ?? "")}</textarea>
            <p class="field-error" id="field-notes-error"></p>
          </div>
        </fieldset>

        <fieldset class="order-step">
          <legend><span class="step-number" aria-hidden="true">3</span> Votre menu</legend>
          ${editing
            ? `<p class="order-fixed-menu"><strong>${escapeHtml(menu.title)}</strong> : ${formatPrice(menu.price)} pour ${menu.minPeople} personnes</p>
               <p class="field-help">${staff
                 ? "Le menu d'une commande ne peut pas être changé."
                 : "Le menu d'une commande ne peut pas être changé. Pour un autre menu, annulez cette commande puis passez-en une nouvelle."}</p>`
            : `<div class="field">
                 <label for="field-menuId">Menu <span class="required" aria-hidden="true">*</span></label>
                 <select id="field-menuId" name="menuId" required aria-describedby="field-menuId-error">
                   <option value="">Chargement des menus…</option>
                 </select>
                 <p class="field-error" id="field-menuId-error"></p>
               </div>`}
          <div id="menu-conditions" aria-live="polite"></div>
        </fieldset>

        <fieldset class="order-step">
          <legend><span class="step-number" aria-hidden="true">4</span> Nombre de personnes</legend>
          ${renderField("peopleCount", "Nombre de personnes", { type: "number", inputmode: "numeric", help: "Choisissez d'abord un menu.", value: values.peopleCount ? String(values.peopleCount) : "" })}
        </fieldset>

        ${staff ? `
          <fieldset class="order-step">
            <legend><span class="step-number" aria-hidden="true">5</span> Contact avec le client</legend>
            <p class="field-help">Une commande ne peut être modifiée qu'après avoir contacté le client.</p>
            ${renderContactFields({ reasonLabel: "Motif de la modification" })}
          </fieldset>` : ""}
      </div>

      <aside class="order-summary" aria-labelledby="summary-title">
        <h2 id="summary-title">Récapitulatif</h2>
        <div id="order-summary-content">${renderStatus("Choisissez un menu pour voir le prix.")}</div>
        ${staff ? "" : `
          <div class="field field-checkbox">
            <input id="field-acceptTerms" name="acceptTerms" type="checkbox" required aria-describedby="field-acceptTerms-error">
            <label for="field-acceptTerms">J'ai lu les conditions du menu et j'accepte les <a href="#/cgv" target="_blank" rel="noopener">conditions générales de vente</a> <span class="required" aria-hidden="true">*</span></label>
            <p class="field-error" id="field-acceptTerms-error"></p>
          </div>`}
        <button class="button button-accent button-large order-submit" type="submit">${editing ? "Enregistrer les modifications" : "Valider ma commande"}</button>
        <p class="field-help">${staff
          ? "Le prix est recalculé. Le client reçoit le nouveau récapitulatif et le motif par e-mail."
          : editing
            ? "Le prix est recalculé selon vos modifications."
            : "Vous pourrez modifier ou annuler votre commande depuis votre espace tant qu'elle n'a pas été acceptée par notre équipe."}</p>
      </aside>
    </form>`;
}

/**
 * Comportement du formulaire : choix du menu, frais de livraison, prix en direct et envoi.
 *
 * @param {object} options
 *   slug        : menu à présélectionner (création)
 *   fixedMenu   : menu imposé (modification)
 *   originalDate: date initiale de la commande (le délai ne s'applique qu'à une nouvelle date)
 *   staff       : modification par l'équipe (délai non imposé, prise de contact vérifiée)
 *   submit      : fonction d'envoi (payload) => Promise
 */
export async function setupForm(root, { slug = null, fixedMenu = null, originalDate = null, staff = false, submit }) {
  const form = root.querySelector("#order-form");
  const message = root.querySelector("#order-message");
  const summary = root.querySelector("#order-summary-content");
  const conditions = root.querySelector("#menu-conditions");
  const select = form.elements.menuId ?? null;
  const people = form.elements.peopleCount;
  const date = form.elements.deliveryDate;
  const time = form.elements.deliveryTime;

  time.min = EARLIEST_TIME;
  time.max = LATEST_TIME;
  time.step = 900;

  const state = {
    menus: [],
    details: new Map(),     // slug → détail (délai, conditions)
    menu: null,
    minDate: null,
    delivery: null,         // { location, deliveryFee } renvoyé par le serveur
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
    const shownCount = validCount ? count : menu.minPeople;
    const price = computePrice(menu, shownCount, state.deliveryStatus === "ok" ? state.delivery : null);

    let deliveryLine;
    if (state.deliveryStatus === "loading") deliveryLine = "Calcul en cours…";
    else if (state.deliveryStatus === "error") deliveryLine = "À vérifier";
    else if (state.deliveryStatus !== "ok") deliveryLine = "Renseignez l'adresse";
    else if (state.delivery.location.inBordeaux) deliveryLine = "Offerte (Bordeaux)";
    else deliveryLine = `${formatPrice(price.deliveryFee)} <small>(${formatKm(state.delivery.location.distanceKm)})</small>`;

    const remaining = price.threshold - shownCount;

    summary.innerHTML = `
      <p class="summary-menu"><strong>${escapeHtml(menu.title)}</strong><br>
        ${formatPrice(price.perPerson)} par personne</p>
      <dl class="summary-lines">
        <div><dt>Menu pour ${shownCount} personnes</dt><dd>${formatPrice(price.menuPrice)}</dd></div>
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

  // --- Menu choisi : nombre minimum, délai et conditions -----------------
  const applyMenu = async (menu) => {
    state.menu = menu;
    if (!menu) {
      conditions.innerHTML = "";
      people.removeAttribute("min");
      renderSummary();
      return;
    }

    people.min = menu.minPeople;
    if (!people.value || Number(people.value) < menu.minPeople) {
      people.value = menu.minPeople;
    }
    form.querySelector("#field-peopleCount-help").textContent =
      `Minimum ${menu.minPeople} personnes. Remise de 10 % dès ${menu.minPeople + DISCOUNT_EXTRA_PEOPLE} personnes.`;
    renderSummary();

    let detail = null;
    try {
      if (!state.details.has(menu.slug)) {
        state.details.set(menu.slug, (await api.get(`menus.php?slug=${encodeURIComponent(menu.slug)}`)).menu);
      }
      detail = state.details.get(menu.slug);
    } catch {
      // Menu retiré de la carte depuis la commande : on garde le délai connu, sans le texte des conditions
    }

    const leadDays = detail?.leadDays ?? menu.leadDays ?? 1;
    // L'équipe fixe la date avec le client : seule une date future est exigée
    state.minDate = earliestDate(staff ? 1 : leadDays);
    date.min = originalDate && originalDate < state.minDate ? originalDate : state.minDate;
    if (date.value && date.value < state.minDate && date.value !== originalDate) date.value = "";
    form.querySelector("#field-deliveryDate-help").textContent = staff
      ? `Délai du menu (${leadDays} jours) non imposé : date convenue avec le client`
      : `À partir du ${formatLongDate(state.minDate)}`;

    conditions.innerHTML = `
      <section class="conditions" aria-labelledby="order-conditions-title">
        <h3 id="order-conditions-title"><span aria-hidden="true">⚠</span> Conditions de ce menu</h3>
        <p><strong>Délai : commande au minimum ${leadDays} jours avant la prestation,
          soit une livraison à partir du ${formatLongDate(earliestDate(leadDays))}.</strong></p>
        ${detail ? `<p>${escapeHtml(detail.conditions)}</p>` : ""}
      </section>`;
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
  people.addEventListener("input", renderSummary);

  // --- Menus ---------------------------------------------------------------
  if (fixedMenu) {
    await applyMenu(fixedMenu);
  } else {
    select.addEventListener("change", () => applyMenu(state.menus.find((menu) => String(menu.id) === select.value) ?? null));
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
        await applyMenu(preselected);
      } else if (slug) {
        showFormMessage(message, "Ce menu n'est plus disponible à la commande. Choisissez-en un autre ci-dessous.");
      }
    } catch {
      select.innerHTML = `<option value="">Menus indisponibles</option>`;
      showFormMessage(message, "Les menus n'ont pas pu être chargés. Merci de réessayer plus tard.");
    }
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
      ...(fixedMenu ? {} : { menuId: "Choisissez un menu." }),
    };
    for (const [name, text] of Object.entries(required)) {
      if (!String(values[name] ?? "").trim()) errors[name] = text;
    }
    if (!errors.deliveryDate && state.minDate && values.deliveryDate < state.minDate && values.deliveryDate !== originalDate) {
      errors.deliveryDate = `Ce menu doit être commandé plus tôt : livraison possible à partir du ${formatLongDate(state.minDate)}.`;
    }
    if (!errors.deliveryTime && (values.deliveryTime < EARLIEST_TIME || values.deliveryTime > LATEST_TIME)) {
      errors.deliveryTime = "Nous livrons entre 8 h et 21 h.";
    }
    const count = Number(values.peopleCount);
    if (state.menu && (!Number.isInteger(count) || count < state.menu.minPeople)) {
      errors.peopleCount = `Ce menu se commande pour ${state.menu.minPeople} personnes minimum.`;
    }
    if (form.elements.acceptTerms && !form.elements.acceptTerms.checked) {
      errors.acceptTerms = "Merci de confirmer avoir lu les conditions du menu et les conditions générales de vente.";
    }
    return staff ? { ...errors, ...contactErrors(values) } : errors;
  };

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    showFormMessage(message, "");
    clearFieldErrors(form);
    const values = formValues(form);
    if (showFieldErrors(form, validate(values))) return;

    const { acceptTerms, ...payload } = values;
    if (payload.menuId !== undefined) payload.menuId = Number(payload.menuId);
    payload.peopleCount = Number(payload.peopleCount);

    try {
      await whileSubmitting(form, () => submit(payload, values));
    } catch (error) {
      if (error instanceof ApiError && error.status === 422 && showFieldErrors(form, error.details.errors)) return;
      showFormMessage(message, error instanceof ApiError ? error.message : "L'enregistrement a échoué. Merci de réessayer.");
      message.scrollIntoView({ block: "center" });
    }
  });
}

/** Création d'une commande. */
export const orderPage = {
  title: "Commander",
  access: ["user"],

  render: () => {
    const user = currentUser();
    return `
      ${renderHero({
        breadcrumb: [["Nos menus", "#/menus"]],
        title: "Commander un menu",
        intro: "Renseignez votre prestation : le prix se met à jour au fur et à mesure.",
      })}
      <section class="section container" id="order-root">
        ${renderForm({
          lastName: user.lastName,
          firstName: user.firstName,
          email: user.email,
          phone: user.phone,
          deliveryAddress: user.address,
          deliveryPostalCode: user.postalCode,
          deliveryCity: user.city,
        })}
      </section>`;
  },

  mount(root, { slug }) {
    return setupForm(root, {
      slug,
      async submit(payload, values) {
        const { order } = await api.post("orders/create.php", payload);
        showConfirmation(root, order, values.email);
      },
    });
  },
};

/** Modification d'une commande en attente (tout sauf le menu). */
export const orderEditPage = {
  title: "Modifier ma commande",
  access: ["user"],

  render: ({ id }) => `
    ${renderHero({
      breadcrumb: [["Mon espace", "#/mon-espace"], ["Commande", `#/mon-espace/commande/${encodeURIComponent(id)}`]],
      title: "Modifier ma commande",
      intro: "Tout est modifiable sauf le menu, tant que notre équipe n'a pas accepté la commande.",
    })}
    <section class="section container" id="order-root">${renderStatus("Chargement de la commande…")}</section>`,

  async mount(root, { id }) {
    const container = root.querySelector("#order-root");
    let order;
    try {
      ({ order } = await api.get(`account/orders.php?id=${encodeURIComponent(id)}`));
    } catch (error) {
      container.innerHTML = renderStatus(error instanceof ApiError ? error.message : "La commande n'a pas pu être chargée.", { error: true });
      return;
    }

    if (!order.canEdit) {
      container.innerHTML = `
        ${renderStatus("Cette commande a déjà été prise en charge par notre équipe : elle ne peut plus être modifiée en ligne.", { error: true })}
        <p class="confirmation-actions"><a class="button" href="#/mon-espace/commande/${order.id}">Retour à la commande</a></p>`;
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
    }, { menu: order.menu });

    await setupForm(root, {
      fixedMenu: order.menu,
      originalDate: order.delivery.date,
      async submit(payload) {
        await api.put(`account/orders.php?id=${order.id}`, payload);
        showToast(`Votre commande ${order.orderNumber} a été modifiée.`);
        navigate(`/mon-espace/commande/${order.id}`, { replace: true });
      },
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
        <a class="button" href="#/mon-espace/commande/${encodeURIComponent(order.id)}">Voir ma commande</a>
        <a class="button button-outline" href="#/menus">Retour aux menus</a>
      </p>
    </div>`;
  root.querySelector(".page-hero p").textContent = "Votre commande a bien été transmise à notre équipe.";
  window.scrollTo(0, 0);
  container.querySelector("h2").focus();
}
