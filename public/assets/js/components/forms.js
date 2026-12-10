/**
 * Outils communs aux formulaires : erreurs par champ (RGAA), bouton d'envoi occupé,
 * affichage du mot de passe et règles de mot de passe vérifiées en direct.
 */
import { escapeHtml } from "../utils.js";

/** Règles identiques à celles du serveur (src/Auth/PasswordPolicy.php). */
export const PASSWORD_RULES = [
  { id: "length", label: "10 caractères minimum", test: (value) => [...value].length >= 10 },
  { id: "upper", label: "une majuscule", test: (value) => /\p{Lu}/u.test(value) },
  { id: "lower", label: "une minuscule", test: (value) => /\p{Ll}/u.test(value) },
  { id: "digit", label: "un chiffre", test: (value) => /\d/.test(value) },
  { id: "special", label: "un caractère spécial (ex. ! ? @ # €)", test: (value) => /[^\p{L}\p{N}\s]/u.test(value) },
];

export function passwordIsValid(value) {
  return PASSWORD_RULES.every((rule) => rule.test(value));
}

/**
 * Champ de formulaire avec libellé, aide et zone d'erreur reliées au champ (aria-describedby).
 * options : type, autocomplete, required, help, inputmode, maxlength, value
 */
export function renderField(name, label, options = {}) {
  const { type = "text", autocomplete, required = true, help, inputmode, maxlength, value = "" } = options;
  const id = `field-${name}`;
  const describedBy = [help ? `${id}-help` : null, `${id}-error`].filter(Boolean).join(" ");
  const attributes = [
    `id="${id}"`,
    `name="${name}"`,
    `type="${type}"`,
    `aria-describedby="${describedBy}"`,
    autocomplete ? `autocomplete="${autocomplete}"` : "",
    inputmode ? `inputmode="${inputmode}"` : "",
    maxlength ? `maxlength="${maxlength}"` : "",
    required ? "required" : "",
    value ? `value="${escapeHtml(value)}"` : "",
  ].filter(Boolean).join(" ");

  const input = type === "password"
    ? `<div class="password-input">
         <input ${attributes}>
         <button class="password-toggle" type="button" aria-pressed="false" aria-controls="${id}">
           <span>Afficher</span><span class="visually-hidden"> le mot de passe</span>
         </button>
       </div>`
    : `<input ${attributes}>`;

  return `
    <div class="field">
      <label for="${id}">${escapeHtml(label)}${required ? ' <span class="required" aria-hidden="true">*</span>' : ""}</label>
      ${help ? `<p class="field-help" id="${id}-help">${escapeHtml(help)}</p>` : ""}
      ${input}
      <p class="field-error" id="${id}-error"></p>
    </div>`;
}

/**
 * Groupe de boutons radio dans un fieldset dont la légende sert de libellé ;
 * l'erreur est reliée au groupe (aria-describedby).
 * choices : [{ value, label }] ; options : help, value (valeur cochée), required
 */
export function renderRadioGroup(name, legend, choices, options = {}) {
  const { help, value = "", required = true } = options;
  const id = `field-${name}`;
  const describedBy = [help ? `${id}-help` : null, `${id}-error`].filter(Boolean).join(" ");

  return `
    <fieldset class="field radio-group" aria-describedby="${describedBy}">
      <legend>${escapeHtml(legend)}${required ? ' <span class="required" aria-hidden="true">*</span>' : ""}</legend>
      ${help ? `<p class="field-help" id="${id}-help">${escapeHtml(help)}</p>` : ""}
      <div class="radio-options">
        ${choices.map((choice, index) => `
          <label class="radio-option">
            <input type="radio" name="${name}" value="${escapeHtml(choice.value)}" id="${id}-${index}"${String(choice.value) === String(value) ? " checked" : ""}${required ? " required" : ""}>
            <span>${escapeHtml(choice.label)}</span>
          </label>`).join("")}
      </div>
      <p class="field-error" id="${id}-error"></p>
    </fieldset>`;
}

/** Liste des règles du mot de passe, cochées au fur et à mesure de la saisie. */
export function renderPasswordRules(fieldName) {
  return `
    <ul class="password-rules" id="password-rules-${fieldName}" aria-label="Le mot de passe doit contenir">
      ${PASSWORD_RULES.map((rule) => `
        <li data-rule="${rule.id}">
          <span class="rule-icon" aria-hidden="true"></span>
          ${escapeHtml(rule.label)}<span class="visually-hidden rule-state"> : non respecté</span>
        </li>`).join("")}
    </ul>`;
}

/** Branche les boutons « Afficher » et la vérification en direct des règles. */
export function enhancePasswordFields(form) {
  form.querySelectorAll(".password-toggle").forEach((button) => {
    button.addEventListener("click", () => {
      const input = form.querySelector(`#${button.getAttribute("aria-controls")}`);
      const visible = input.type === "password";
      input.type = visible ? "text" : "password";
      button.setAttribute("aria-pressed", String(visible));
      button.firstElementChild.textContent = visible ? "Masquer" : "Afficher";
    });
  });

  form.querySelectorAll(".password-rules").forEach((list) => {
    const input = form.elements[list.id.replace("password-rules-", "")];
    const update = () => {
      PASSWORD_RULES.forEach((rule) => {
        const item = list.querySelector(`[data-rule="${rule.id}"]`);
        const ok = rule.test(input.value);
        item.classList.toggle("is-valid", ok);
        item.querySelector(".rule-state").textContent = ok ? " : respecté" : " : non respecté";
      });
    };
    input.addEventListener("input", update);
    update();
  });
}

/** Valeurs du formulaire sous forme d'objet (les mots de passe ne sont pas modifiés). */
export function formValues(form) {
  return Object.fromEntries(
    [...new FormData(form).entries()].map(([key, value]) => [key, typeof value === "string" ? value : ""])
  );
}

/** Affiche les erreurs { champ: message } et place le focus sur le premier champ en erreur. */
export function showFieldErrors(form, errors = {}) {
  clearFieldErrors(form);
  let first = null;
  for (const [name, message] of Object.entries(errors)) {
    const element = form.elements[name];
    const error = form.querySelector(`#field-${name}-error`);
    if (!element || !error) continue;
    // Groupe de boutons radio : chaque bouton est signalé, le focus va sur le premier
    const inputs = element instanceof RadioNodeList ? [...element] : [element];
    inputs.forEach((input) => input.setAttribute("aria-invalid", "true"));
    error.textContent = message;
    first ??= inputs[0];
  }
  first?.focus();
  return first !== null;
}

export function clearFieldErrors(form) {
  form.querySelectorAll("[aria-invalid]").forEach((input) => input.removeAttribute("aria-invalid"));
  form.querySelectorAll(".field-error").forEach((error) => { error.textContent = ""; });
}

/** Message global du formulaire (succès ou erreur), annoncé aux lecteurs d'écran. */
export function showFormMessage(container, message, { error = true } = {}) {
  container.innerHTML = message
    ? `<p class="form-message ${error ? "is-error" : "is-success"}" role="${error ? "alert" : "status"}">${escapeHtml(message)}</p>`
    : "";
}

/** Désactive le bouton pendant l'envoi pour éviter les doubles soumissions. */
export async function whileSubmitting(form, task) {
  const button = form.querySelector('[type="submit"]');
  const label = button.textContent;
  button.disabled = true;
  button.setAttribute("aria-busy", "true");
  button.textContent = "Envoi en cours…";
  try {
    return await task();
  } finally {
    button.disabled = false;
    button.removeAttribute("aria-busy");
    button.textContent = label;
  }
}
