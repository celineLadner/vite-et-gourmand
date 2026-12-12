/**
 * Espace de gestion : plats (entrées, plats, desserts) et leurs allergènes.
 */
import { api, ApiError } from "../../api.js";
import { navigate } from "../../router.js";
import { renderField, renderRadioGroup, formValues, showFieldErrors, clearFieldErrors, showFormMessage, whileSubmitting } from "../../components/forms.js";
import { showToast } from "../../components/toast.js";
import { escapeHtml, renderStatus } from "../../utils.js";
import { STAFF_ACCESS, renderStaffHero, askConfirmation } from "./common.js";

const DISHES_CRUMB = ["Plats", "#/gestion/plats"];
const COURSE_TITLES = { starter: "Entrées", main: "Plats", dessert: "Desserts" };

function renderDishItem(dish) {
  return `
    <li class="dish-admin-item">
      <div>
        <h3><a href="#/gestion/plats/${dish.id}">${escapeHtml(dish.name)}</a></h3>
        ${dish.description ? `<p>${escapeHtml(dish.description)}</p>` : ""}
        <p class="table-muted">Allergènes : ${dish.allergens.length ? escapeHtml(dish.allergens.join(", ")) : "aucun"}</p>
        <p class="table-muted">${dish.menus.length ? `Dans : ${escapeHtml(dish.menus.join(", "))}` : "Proposé dans aucun menu"}</p>
      </div>
      <div class="table-actions">
        <a class="button button-small" href="#/gestion/plats/${dish.id}">Modifier<span class="visually-hidden"> ${escapeHtml(dish.name)}</span></a>
        ${dish.menus.length ? "" : `<button class="button button-small button-outline" type="button" data-delete="${dish.id}" data-name="${escapeHtml(dish.name)}">Supprimer<span class="visually-hidden"> ${escapeHtml(dish.name)}</span></button>`}
      </div>
    </li>`;
}

export const staffDishesPage = {
  title: "Plats",
  access: STAFF_ACCESS,

  render: () => `
    ${renderStaffHero({ title: "Plats", intro: "Les plats et leurs allergènes, à associer ensuite aux menus." })}
    <section class="section container">
      <div class="section-header-inline">
        <p class="field-help">Un plat encore proposé dans un menu ne peut pas être supprimé : retirez-le d'abord du menu.</p>
        <a class="button button-accent" href="#/gestion/plats/nouveau">Nouveau plat</a>
      </div>
      <div id="delete-confirm"></div>
      <div id="dishes-results">${renderStatus("Chargement des plats…")}</div>
    </section>`,

  async mount(root) {
    const results = root.querySelector("#dishes-results");
    const confirm = root.querySelector("#delete-confirm");

    const load = async () => {
      try {
        const { dishes } = await api.get("staff/dishes.php");
        results.innerHTML = Object.entries(COURSE_TITLES).map(([course, title]) => {
          const items = dishes.filter((dish) => dish.course === course);
          return `
            <section class="dish-admin-group" aria-labelledby="course-${course}">
              <h2 id="course-${course}">${title} <span class="table-muted">(${items.length})</span></h2>
              ${items.length ? `<ul class="dish-admin-list">${items.map(renderDishItem).join("")}</ul>` : renderStatus("Aucun plat dans cette catégorie.")}
            </section>`;
        }).join("");
      } catch (error) {
        results.innerHTML = renderStatus(error instanceof ApiError ? error.message : "Les plats n'ont pas pu être chargés.", { error: true });
      }
    };

    results.addEventListener("click", (event) => {
      const button = event.target.closest("[data-delete]");
      if (!button) return;
      askConfirmation(confirm, {
        message: `Supprimer définitivement le plat « ${button.dataset.name} » ?`,
        confirmLabel: "Oui, supprimer",
        returnFocus: button,
        async onConfirm() {
          try {
            const result = await api.delete(`staff/dishes.php?id=${button.dataset.delete}`);
            showToast(result.message);
            await load();
            root.querySelector("h1").focus();
          } catch (error) {
            showToast(error instanceof ApiError ? error.message : "La suppression a échoué.");
          }
        },
      });
    });

    await load();
  },
};

function renderDishForm(dish, allergens, courses) {
  const selected = new Set(dish.allergenIds ?? []);
  return `
    <div id="dish-message"></div>
    <form id="dish-form" class="staff-form auth-card" novalidate>
      ${renderField("name", "Nom du plat", { maxlength: 150, value: dish.name })}
      <div class="field">
        <label for="field-description">Description (facultative)</label>
        <textarea id="field-description" name="description" rows="2" maxlength="255" aria-describedby="field-description-error">${escapeHtml(dish.description ?? "")}</textarea>
        <p class="field-error" id="field-description-error"></p>
      </div>
      ${renderRadioGroup("course", "Catégorie", Object.entries(courses).map(([value, label]) => ({ value, label })), { value: dish.course ?? "" })}
      <fieldset class="field" aria-describedby="field-allergenIds-help field-allergenIds-error">
        <legend>Allergènes</legend>
        <p class="field-help" id="field-allergenIds-help">Les 14 allergènes à déclarer obligatoirement. Ils sont affichés sur la fiche des menus.</p>
        <div class="checkbox-grid">
          ${allergens.map((allergen) => `
            <label class="checkbox-option">
              <input type="checkbox" name="allergenIds" value="${allergen.id}"${selected.has(allergen.id) ? " checked" : ""}>
              <span>${escapeHtml(allergen.label)}</span>
            </label>`).join("")}
        </div>
        <p class="field-error" id="field-allergenIds-error"></p>
      </fieldset>
      ${dish.menus?.length ? `<p class="notice">Ce plat figure dans : ${escapeHtml(dish.menus.join(", "))}. Les modifications s'appliquent à tous ces menus.</p>` : ""}
      <div class="staff-form-actions">
        <button class="button button-accent" type="submit">${dish.id ? "Enregistrer le plat" : "Créer le plat"}</button>
        <a class="button button-outline" href="#/gestion/plats">Retour à la liste</a>
      </div>
    </form>`;
}

export const staffDishFormPage = {
  title: ({ id }) => (id ? "Modifier un plat" : "Nouveau plat"),
  access: STAFF_ACCESS,

  render: ({ id }) => `
    ${renderStaffHero({ title: id ? "Modifier le plat" : "Nouveau plat", crumbs: [DISHES_CRUMB] })}
    <section class="section container" id="dish-root">${renderStatus("Chargement du formulaire…")}</section>`,

  async mount(root, { id }) {
    const container = root.querySelector("#dish-root");
    let data;
    try {
      data = await api.get("staff/dishes.php");
    } catch (error) {
      container.innerHTML = renderStatus(error instanceof ApiError ? error.message : "Le formulaire n'a pas pu être chargé.", { error: true });
      return;
    }

    const dish = id ? data.dishes.find((item) => String(item.id) === id) : {};
    if (!dish) {
      container.innerHTML = `${renderStatus("Ce plat est introuvable.", { error: true })}
        <p class="confirmation-actions"><a class="button" href="#/gestion/plats">Retour aux plats</a></p>`;
      return;
    }
    container.innerHTML = renderDishForm(dish, data.allergens, data.courses);
    if (dish.name) root.querySelector(".breadcrumb [aria-current]").textContent = dish.name;

    const form = container.querySelector("#dish-form");
    const message = container.querySelector("#dish-message");
    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      showFormMessage(message, "");
      clearFieldErrors(form);
      const { name, description, course } = formValues(form);
      const payload = {
        name,
        description,
        course: course ?? "",
        allergenIds: [...form.querySelectorAll("input[name=allergenIds]:checked")].map((input) => Number(input.value)),
      };

      const errors = {};
      if (name.trim().length < 3) errors.name = "Le nom du plat doit contenir au moins 3 caractères.";
      if (!payload.course) errors.course = "Choisissez entrée, plat ou dessert.";
      if (showFieldErrors(form, errors)) return;

      try {
        const result = await whileSubmitting(form, () => (dish.id
          ? api.put(`staff/dishes.php?id=${dish.id}`, payload)
          : api.post("staff/dishes.php", payload)));
        showToast(result.message);
        navigate("/gestion/plats");
      } catch (error) {
        if (error instanceof ApiError && error.status === 422 && showFieldErrors(form, error.details.errors)) return;
        showFormMessage(message, error instanceof ApiError ? error.message : "L'enregistrement a échoué. Merci de réessayer.");
      }
    });
  },
};
