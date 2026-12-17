/**
 * Page Contact : formulaire (adresse e-mail, titre, message) envoyé par e-mail à l'entreprise.
 * Le serveur revérifie chaque champ et limite le nombre d'envois.
 */
import { api, ApiError } from "../api.js";
import {
  renderField, formValues, showFieldErrors, showFormMessage, whileSubmitting, clearFieldErrors,
} from "../components/forms.js";
import { currentUser } from "../session.js";

/** Mêmes limites que le serveur (src/Contact/ContactService.php). */
const TITLE = { min: 5, max: 150 };
const MESSAGE = { min: 20, max: 2000 };

function lengthError(value, label, { min, max }) {
  const length = [...value].length;
  if (length === 0) return `${label} est obligatoire.`;
  if (length < min) return `${label} doit contenir au moins ${min} caractères.`;
  if (length > max) return `${label} ne doit pas dépasser ${max} caractères.`;
  return null;
}

function contactErrors({ email, title, message }) {
  const errors = {
    email: email.trim() === ""
      ? "L'adresse e-mail est obligatoire."
      : /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim()) ? null : "L'adresse e-mail n'est pas valide (ex. prenom.nom@exemple.fr).",
    title: lengthError(title.trim().replace(/\s+/g, " "), "Le titre", TITLE),
    message: lengthError(message.trim(), "Votre message", MESSAGE),
  };
  return Object.fromEntries(Object.entries(errors).filter(([, error]) => error));
}

export const contactPage = {
  title: "Contact",

  render: () => `
    <section class="page-hero">
      <div class="container">
        <span class="eyebrow">Contact</span>
        <h1>Parlons de votre événement</h1>
        <p>Une question sur un menu, une demande particulière ou un grand événement à préparer&nbsp;? Écrivez-nous : Julie ou José vous répondent par e-mail sous 48 heures.</p>
      </div>
    </section>
    <section class="section container contact-layout">
      <div class="auth-card">
        <h2>Nous écrire</h2>
        <p class="field-help">Tous les champs sont obligatoires.</p>
        <div id="contact-message"></div>
        <form id="contact-form" novalidate>
          ${renderField("email", "Votre adresse e-mail", {
            type: "email", autocomplete: "email", maxlength: 254, value: currentUser()?.email ?? "",
            help: "Nous l'utiliserons uniquement pour vous répondre.",
          })}
          ${renderField("title", "Titre", { maxlength: TITLE.max, help: "Par exemple : mariage de 80 personnes en juin." })}
          <div class="field">
            <label for="field-message">Votre message <span class="required" aria-hidden="true">*</span></label>
            <p class="field-help" id="field-message-help">Entre ${MESSAGE.min} et ${MESSAGE.max} caractères. <span id="message-count">0 caractère saisi.</span></p>
            <textarea id="field-message" name="message" rows="8" maxlength="${MESSAGE.max}" required
              aria-describedby="field-message-help field-message-error"></textarea>
            <p class="field-error" id="field-message-error"></p>
          </div>
          <div class="contact-trap" aria-hidden="true">
            <label for="field-website">Ne pas remplir ce champ</label>
            <input id="field-website" name="website" type="text" tabindex="-1" autocomplete="off">
          </div>
          <button class="button button-large" type="submit">Envoyer le message</button>
        </form>
      </div>

      <aside class="contact-aside" aria-labelledby="contact-aside-title">
        <h2 id="contact-aside-title">Nos coordonnées</h2>
        <ul class="contact-details">
          <li><span class="contact-label">Adresse</span>12 quai des Chartrons, 33000 Bordeaux</li>
          <li><span class="contact-label">Téléphone</span><a href="tel:+33556000000">05 56 00 00 00</a></li>
          <li><span class="contact-label">E-mail</span><a href="mailto:contact@vite-gourmand.test">contact@vite-gourmand.test</a></li>
        </ul>
        <p>Nos horaires d'ouverture figurent en bas de chaque page.</p>
        <p>Pour commander un menu, choisissez-le directement dans <a href="#/menus">notre carte</a> : vous connaîtrez le prix tout de suite.</p>
        <p class="notice"><strong>Site de démonstration :</strong> les messages arrivent dans une boîte de test et ne sont lus par personne.</p>
      </aside>
    </section>`,

  mount(root) {
    const form = root.querySelector("#contact-form");
    const message = root.querySelector("#contact-message");
    const textarea = form.elements.message;
    const count = root.querySelector("#message-count");

    const updateCount = () => {
      const length = [...textarea.value.trim()].length;
      count.textContent = `${length} caractère${length > 1 ? "s" : ""} saisi${length > 1 ? "s" : ""}.`;
    };
    textarea.addEventListener("input", updateCount);

    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      clearFieldErrors(form);
      showFormMessage(message, "");
      const values = formValues(form);
      if (showFieldErrors(form, contactErrors(values))) return;

      try {
        const result = await whileSubmitting(form, () => api.post("contact.php", values));
        form.reset();
        form.elements.email.value = currentUser()?.email ?? "";
        updateCount();
        showFormMessage(message, result.message, { error: false });
        message.querySelector(".form-message").setAttribute("tabindex", "-1");
        message.querySelector(".form-message").focus();
      } catch (error) {
        if (error instanceof ApiError && error.status === 422 && showFieldErrors(form, error.details.errors)) return;
        showFormMessage(message, error instanceof ApiError ? error.message : "Votre message n'a pas pu être envoyé. Merci de réessayer.");
      }
    });
  },
};
