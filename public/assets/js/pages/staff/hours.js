/**
 * Espace de gestion : horaires d'ouverture (affichés dans le pied de page de toutes les pages).
 */
import { api, ApiError } from "../../api.js";
import { showFieldErrors, clearFieldErrors, showFormMessage, whileSubmitting } from "../../components/forms.js";
import { loadOpeningHours } from "../../components/footer.js";
import { escapeHtml, renderStatus } from "../../utils.js";
import { STAFF_ACCESS, renderStaffHero } from "./common.js";

function renderDay(day) {
  const time = (name, label, value) => `
    <div class="field">
      <label for="field-${name}-${day.day}">${label}<span class="visually-hidden"> le ${escapeHtml(day.label.toLowerCase())}</span></label>
      <input id="field-${name}-${day.day}" name="${name}-${day.day}" type="time" value="${escapeHtml(value ?? "")}"
        ${day.closed ? "disabled" : ""} aria-describedby="field-${name}-${day.day}-error">
      <p class="field-error" id="field-${name}-${day.day}-error"></p>
    </div>`;

  return `
    <fieldset class="hours-day">
      <legend>${escapeHtml(day.label)}</legend>
      <div class="field field-checkbox">
        <input id="closed-${day.day}" name="closed-${day.day}" type="checkbox" data-day="${day.day}"${day.closed ? " checked" : ""}>
        <label for="closed-${day.day}">Fermé</label>
      </div>
      ${time("opensAt", "Ouverture", day.opensAt)}
      ${time("closesAt", "Fermeture", day.closesAt)}
    </fieldset>`;
}

export const staffHoursPage = {
  title: "Horaires",
  access: STAFF_ACCESS,

  render: () => `
    ${renderStaffHero({ title: "Horaires d'ouverture", intro: "Ils sont affichés en bas de toutes les pages du site." })}
    <section class="section container" id="hours-root">${renderStatus("Chargement des horaires…")}</section>`,

  async mount(root) {
    const container = root.querySelector("#hours-root");
    let hours;
    try {
      ({ hours } = await api.get("hours.php"));
    } catch (error) {
      container.innerHTML = renderStatus(error instanceof ApiError ? error.message : "Les horaires n'ont pas pu être chargés.", { error: true });
      return;
    }

    container.innerHTML = `
      <div id="hours-message"></div>
      <form id="hours-form" class="hours-form" novalidate>
        ${hours.map(renderDay).join("")}
        <div class="staff-form-actions">
          <button class="button button-accent" type="submit">Enregistrer les horaires</button>
        </div>
      </form>`;
    const form = container.querySelector("#hours-form");
    const message = container.querySelector("#hours-message");

    // « Fermé » désactive les heures du jour (elles ne sont pas envoyées)
    form.addEventListener("change", (event) => {
      const day = event.target.dataset.day;
      if (!day) return;
      ["opensAt", "closesAt"].forEach((name) => { form.elements[`${name}-${day}`].disabled = event.target.checked; });
    });

    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      showFormMessage(message, "");
      clearFieldErrors(form);
      const payload = {
        hours: hours.map(({ day }) => ({
          day,
          closed: form.elements[`closed-${day}`].checked,
          opensAt: form.elements[`opensAt-${day}`].value,
          closesAt: form.elements[`closesAt-${day}`].value,
        })),
      };

      try {
        const result = await whileSubmitting(form, () => api.put("staff/hours.php", payload));
        showFormMessage(message, result.message, { error: false });
        loadOpeningHours();
      } catch (error) {
        if (error instanceof ApiError && error.status === 422 && showFieldErrors(form, error.details.errors)) return;
        showFormMessage(message, error instanceof ApiError ? error.message : "L'enregistrement a échoué. Merci de réessayer.");
      }
    });
  },
};
