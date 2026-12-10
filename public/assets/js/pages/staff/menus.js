/**
 * Espace de gestion : menus.
 * - liste de tous les menus (y compris ceux retirés de la carte) ;
 * - formulaire de création et de modification : informations, conditions, plats proposés et galerie de photos.
 */
import { api, ApiError } from "../../api.js";
import { navigate } from "../../router.js";
import { renderField, showFieldErrors, clearFieldErrors, showFormMessage, whileSubmitting } from "../../components/forms.js";
import { showToast } from "../../components/toast.js";
import { escapeHtml, formatPrice, renderStatus } from "../../utils.js";
import { STAFF_ACCESS, renderStaffHero, askConfirmation } from "./common.js";

const MENUS_CRUMB = ["Menus", "#/gestion/menus"];
const COURSES = [["starter", "Entrées"], ["main", "Plats"], ["dessert", "Desserts"]];
const MAX_IMAGES = 8;
const MAX_IMAGE_MB = 3;

// --- Liste --------------------------------------------------------------------

function renderMenuRow(menu) {
  return `
    <tr>
      <th scope="row">
        <a href="#/gestion/menus/${menu.id}">${escapeHtml(menu.title)}</a>
        ${menu.isActive ? "" : '<br><span class="tag tag-muted">Retiré de la carte</span>'}
      </th>
      <td>${escapeHtml(menu.theme)}<br><span class="table-muted">${escapeHtml(menu.diet)}</span></td>
      <td class="table-number">${formatPrice(menu.price)}<br><span class="table-muted">${menu.minPeople} pers.</span></td>
      <td class="table-number">${menu.stock === 0 ? '<strong class="text-danger">Épuisé</strong>' : menu.stock}</td>
      <td class="table-number">${menu.leadDays} j</td>
      <td class="table-number">${menu.ordersCount}</td>
      <td>
        <div class="table-actions">
          <a class="button button-small" href="#/gestion/menus/${menu.id}">Modifier<span class="visually-hidden"> ${escapeHtml(menu.title)}</span></a>
          ${menu.isActive ? `<a class="button button-small button-outline" href="#/menu/${encodeURIComponent(menu.slug)}">Voir<span class="visually-hidden"> la fiche de ${escapeHtml(menu.title)}</span></a>` : ""}
          ${menu.ordersCount === 0
            ? `<button class="button button-small button-outline" type="button" data-delete="${menu.id}" data-title="${escapeHtml(menu.title)}">Supprimer<span class="visually-hidden"> ${escapeHtml(menu.title)}</span></button>`
            : ""}
        </div>
      </td>
    </tr>`;
}

export const staffMenusPage = {
  title: "Menus",
  access: STAFF_ACCESS,

  render: () => `
    ${renderStaffHero({ title: "Menus", intro: "Créez, modifiez ou retirez les menus proposés sur le site." })}
    <section class="section container">
      <div class="section-header-inline">
        <p class="field-help">Un menu déjà commandé ne peut pas être supprimé : retirez-le de la carte depuis sa fiche.</p>
        <a class="button button-accent" href="#/gestion/menus/nouveau">Nouveau menu</a>
      </div>
      <div id="delete-confirm"></div>
      <div id="menus-results">${renderStatus("Chargement des menus…")}</div>
    </section>`,

  async mount(root) {
    const results = root.querySelector("#menus-results");
    const confirm = root.querySelector("#delete-confirm");

    const load = async () => {
      try {
        const { menus } = await api.get("staff/menus.php");
        results.innerHTML = menus.length ? `
          <div class="table-wrapper" role="region" aria-labelledby="menus-caption" tabindex="0">
            <table class="data-table">
              <caption id="menus-caption" class="visually-hidden">Menus : ceux proposés sur la carte d'abord</caption>
              <thead><tr>
                <th scope="col">Menu</th><th scope="col">Thème et régime</th><th scope="col" class="table-number">Prix</th>
                <th scope="col" class="table-number">Stock</th><th scope="col" class="table-number">Délai</th>
                <th scope="col" class="table-number">Commandes</th><th scope="col">Actions</th>
              </tr></thead>
              <tbody>${menus.map(renderMenuRow).join("")}</tbody>
            </table>
          </div>` : renderStatus("Aucun menu pour le moment.");
      } catch (error) {
        results.innerHTML = renderStatus(error instanceof ApiError ? error.message : "Les menus n'ont pas pu être chargés.", { error: true });
      }
    };

    results.addEventListener("click", (event) => {
      const button = event.target.closest("[data-delete]");
      if (!button) return;
      askConfirmation(confirm, {
        message: `Supprimer définitivement le menu « ${button.dataset.title} » ?`,
        confirmLabel: "Oui, supprimer",
        returnFocus: button,
        async onConfirm() {
          try {
            const result = await api.delete(`staff/menus.php?id=${button.dataset.delete}`);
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

// --- Formulaire ---------------------------------------------------------------

function renderTextarea(name, label, { value = "", help, rows = 4, maxlength = 2000 } = {}) {
  const id = `field-${name}`;
  return `
    <div class="field">
      <label for="${id}">${escapeHtml(label)} <span class="required" aria-hidden="true">*</span></label>
      ${help ? `<p class="field-help" id="${id}-help">${escapeHtml(help)}</p>` : ""}
      <textarea id="${id}" name="${name}" rows="${rows}" maxlength="${maxlength}" required
        aria-describedby="${help ? `${id}-help ` : ""}${id}-error">${escapeHtml(value)}</textarea>
      <p class="field-error" id="${id}-error"></p>
    </div>`;
}

function renderSelect(name, label, options, value) {
  const id = `field-${name}`;
  return `
    <div class="field">
      <label for="${id}">${escapeHtml(label)} <span class="required" aria-hidden="true">*</span></label>
      <select id="${id}" name="${name}" required aria-describedby="${id}-error">
        <option value="">Choisissez…</option>
        ${options.map((option) => `<option value="${option.id}"${option.id === value ? " selected" : ""}>${escapeHtml(option.label)}</option>`).join("")}
      </select>
      <p class="field-error" id="${id}-error"></p>
    </div>`;
}

function renderDishChoices(dishes, selectedIds) {
  const selected = new Set(selectedIds);
  return `
    <fieldset class="field menu-dishes" aria-describedby="field-dishIds-help field-dishIds-error">
      <legend>Plats proposés <span class="required" aria-hidden="true">*</span></legend>
      <p class="field-help" id="field-dishIds-help">Au moins une entrée, un plat et un dessert. Un plat peut figurer dans plusieurs menus.
        <a href="#/gestion/plats/nouveau">Créer un plat</a></p>
      <div class="dish-columns">
        ${COURSES.map(([course, label]) => `
          <div class="dish-column">
            <p class="dish-column-title">${label}</p>
            ${dishes.filter((dish) => dish.course === course).map((dish) => `
              <label class="checkbox-option">
                <input type="checkbox" name="dishIds" value="${dish.id}"${selected.has(dish.id) ? " checked" : ""}>
                <span>${escapeHtml(dish.name)}</span>
              </label>`).join("")}
          </div>`).join("")}
      </div>
      <p class="field-error" id="field-dishIds-error"></p>
    </fieldset>`;
}

function renderGallery(images) {
  if (!images.length) return `<p class="field-help">Aucune photo pour le moment.</p>`;
  return `
    <ol class="gallery-editor">
      ${images.map((image, index) => `
        <li class="gallery-item">
          <img src="${escapeHtml(image.url)}" alt="" width="160" height="110" loading="lazy">
          <div class="field">
            <label for="image-alt-${index}">Description de la photo ${index + 1} <span class="required" aria-hidden="true">*</span></label>
            <input id="image-alt-${index}" type="text" maxlength="255" required value="${escapeHtml(image.alt)}" data-alt="${index}"
              aria-describedby="image-alt-help field-images-error">
          </div>
          <div class="gallery-item-actions">
            ${index > 0 ? `<button class="button button-small button-outline" type="button" data-move="${index}">Placer en premier<span class="visually-hidden"> (photo ${index + 1})</span></button>` : '<span class="tag">Photo principale</span>'}
            <button class="button button-small button-outline" type="button" data-remove="${index}">Retirer<span class="visually-hidden"> la photo ${index + 1}</span></button>
          </div>
        </li>`).join("")}
    </ol>`;
}

function renderMenuForm(menu, options) {
  return `
    <div id="menu-message"></div>
    <form id="menu-form" class="staff-form" novalidate>
      <p class="field-help">Tous les champs marqués d'un astérisque (<span aria-hidden="true">*</span><span class="visually-hidden">étoile</span>) sont obligatoires.</p>

      <fieldset class="card staff-fieldset">
        <legend>Présentation</legend>
        ${renderField("title", "Titre", { maxlength: 150, value: menu.title })}
        ${renderTextarea("description", "Description", { value: menu.description, help: "Présentation affichée sur la carte et sur la fiche du menu." })}
        <div class="field-row">
          ${renderSelect("themeId", "Thème", options.themes, menu.themeId)}
          ${renderSelect("dietId", "Régime", options.diets, menu.dietId)}
        </div>
      </fieldset>

      <fieldset class="card staff-fieldset">
        <legend>Prix, stock et conditions</legend>
        <div class="field-row">
          ${renderField("minPeople", "Nombre minimum de personnes", { type: "number", inputmode: "numeric", value: menu.minPeople ? String(menu.minPeople) : "" })}
          ${renderField("price", "Prix pour ce nombre de personnes (€)", { inputmode: "decimal", maxlength: 9, help: "Ex. 168,50", value: menu.price ? String(menu.price).replace(".", ",") : "" })}
        </div>
        <div class="field-row">
          ${renderField("stock", "Stock (commandes encore possibles)", { type: "number", inputmode: "numeric", value: menu.stock !== undefined ? String(menu.stock) : "" })}
          ${renderField("leadDays", "Délai de commande (jours)", { type: "number", inputmode: "numeric", value: menu.leadDays !== undefined ? String(menu.leadDays) : "" })}
        </div>
        ${renderTextarea("conditions", "Conditions du menu", { value: menu.conditions, help: "Mises en évidence sur la fiche du menu et à la commande : délai, conservation, matériel prêté…" })}
        <div class="field field-checkbox">
          <input id="field-isActive" name="isActive" type="checkbox"${menu.isActive === false ? "" : " checked"}>
          <label for="field-isActive">Proposé sur la carte</label>
        </div>
      </fieldset>

      <fieldset class="card staff-fieldset">
        <legend>Composition</legend>
        ${renderDishChoices(options.dishes, menu.dishIds ?? [])}
      </fieldset>

      <fieldset class="card staff-fieldset" aria-describedby="field-images-error">
        <legend>Galerie de photos</legend>
        <p class="field-help" id="image-alt-help">Décrivez chaque photo en quelques mots : la description est lue aux personnes aveugles ou malvoyantes.</p>
        <div id="gallery">${renderGallery(menu.images ?? [])}</div>
        <div class="field upload-field">
          <label for="field-images">Ajouter une photo</label>
          <p class="field-help" id="field-images-help">JPEG, PNG ou WebP, ${MAX_IMAGE_MB} Mo maximum, ${MAX_IMAGES} photos au plus.</p>
          <input id="field-images" name="images" type="file" accept="image/jpeg,image/png,image/webp" aria-describedby="field-images-help field-images-error">
          <p class="field-error" id="field-images-error"></p>
          <p class="field-help" id="upload-status" role="status" aria-live="polite"></p>
        </div>
      </fieldset>

      <div class="staff-form-actions">
        <button class="button button-accent button-large" type="submit">${menu.id ? "Enregistrer le menu" : "Créer le menu"}</button>
        <a class="button button-outline" href="#/gestion/menus">Retour à la liste</a>
      </div>
    </form>`;
}

function mountMenuForm(root, menu) {
  const form = root.querySelector("#menu-form");
  const message = root.querySelector("#menu-message");
  const gallery = root.querySelector("#gallery");
  const upload = form.elements.images;
  const uploadStatus = root.querySelector("#upload-status");
  const images = [...(menu.images ?? [])];

  const renderImages = (focusSelector) => {
    gallery.innerHTML = renderGallery(images);
    upload.disabled = images.length >= MAX_IMAGES;
    if (focusSelector) gallery.querySelector(focusSelector)?.focus();
  };
  renderImages();

  gallery.addEventListener("input", (event) => {
    const index = event.target.dataset.alt;
    if (index !== undefined) images[Number(index)].alt = event.target.value;
  });
  gallery.addEventListener("click", (event) => {
    const move = event.target.closest("[data-move]");
    const remove = event.target.closest("[data-remove]");
    if (move) {
      images.unshift(...images.splice(Number(move.dataset.move), 1));
      renderImages("#image-alt-0");
      uploadStatus.textContent = "Photo placée en premier.";
    } else if (remove) {
      images.splice(Number(remove.dataset.remove), 1);
      renderImages();
      uploadStatus.textContent = "Photo retirée de la galerie (effectif à l'enregistrement).";
      upload.focus();
    }
  });

  upload.addEventListener("change", async () => {
    const file = upload.files[0];
    const error = root.querySelector("#field-images-error");
    error.textContent = "";
    upload.removeAttribute("aria-invalid");
    if (!file) return;
    if (file.size > MAX_IMAGE_MB * 1024 * 1024) {
      error.textContent = `L'image ne doit pas dépasser ${MAX_IMAGE_MB} Mo.`;
      upload.setAttribute("aria-invalid", "true");
      upload.value = "";
      return;
    }

    uploadStatus.textContent = "Envoi de la photo…";
    const data = new FormData();
    data.append("image", file);
    try {
      const { url } = await api.upload("staff/menu-images.php", data);
      images.push({ url, alt: "" });
      renderImages(`#image-alt-${images.length - 1}`);
      uploadStatus.textContent = "Photo ajoutée : décrivez-la en quelques mots.";
    } catch (failure) {
      uploadStatus.textContent = "";
      error.textContent = failure instanceof ApiError ? failure.message : "La photo n'a pas pu être envoyée.";
      upload.setAttribute("aria-invalid", "true");
    }
    upload.value = "";
  });

  const payload = () => ({
    title: form.elements.title.value,
    description: form.elements.description.value,
    themeId: Number(form.elements.themeId.value) || null,
    dietId: Number(form.elements.dietId.value) || null,
    minPeople: form.elements.minPeople.value,
    price: form.elements.price.value.trim(),
    stock: form.elements.stock.value,
    leadDays: form.elements.leadDays.value,
    conditions: form.elements.conditions.value,
    isActive: form.elements.isActive.checked,
    dishIds: [...form.querySelectorAll("input[name=dishIds]:checked")].map((input) => Number(input.value)),
    images,
  });

  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    showFormMessage(message, "");
    clearFieldErrors(form);

    // Une description de photo trop courte est signalée sur le champ de la photo concernée
    const missingAlt = images.findIndex((image) => image.alt.trim().length < 5);
    if (missingAlt !== -1) {
      const altInput = gallery.querySelector(`#image-alt-${missingAlt}`);
      root.querySelector("#field-images-error").textContent = `Décrivez la photo ${missingAlt + 1} en 5 caractères au moins.`;
      altInput.setAttribute("aria-invalid", "true");
      altInput.focus();
      return;
    }

    try {
      const result = await whileSubmitting(form, () => (menu.id
        ? api.put(`staff/menus.php?id=${menu.id}`, payload())
        : api.post("staff/menus.php", payload())));
      showToast(result.message);
      navigate("/gestion/menus");
    } catch (error) {
      if (error instanceof ApiError && error.status === 422 && showFieldErrors(form, error.details.errors)) return;
      showFormMessage(message, error instanceof ApiError ? error.message : "L'enregistrement a échoué. Merci de réessayer.");
      message.scrollIntoView({ block: "center" });
    }
  });
}

export const staffMenuFormPage = {
  title: ({ id }) => (id ? "Modifier un menu" : "Nouveau menu"),
  access: STAFF_ACCESS,

  render: ({ id }) => `
    ${renderStaffHero({ title: id ? "Modifier le menu" : "Nouveau menu", crumbs: [MENUS_CRUMB] })}
    <section class="section container" id="menu-root">${renderStatus("Chargement du formulaire…")}</section>`,

  async mount(root, { id }) {
    const container = root.querySelector("#menu-root");
    try {
      const [options, data] = await Promise.all([
        api.get("staff/menus.php?options=1"),
        id ? api.get(`staff/menus.php?id=${encodeURIComponent(id)}`) : Promise.resolve({ menu: {} }),
      ]);
      container.innerHTML = renderMenuForm(data.menu, options);
      if (data.menu.title) root.querySelector(".breadcrumb [aria-current]").textContent = data.menu.title;
      mountMenuForm(root, data.menu);
    } catch (error) {
      container.innerHTML = `
        ${renderStatus(error instanceof ApiError ? error.message : "Le menu n'a pas pu être chargé.", { error: true })}
        <p class="confirmation-actions"><a class="button" href="#/gestion/menus">Retour aux menus</a></p>`;
    }
  },
};
