/**
 * Modification des informations personnelles et du mot de passe (tous les rôles).
 */
import { api, ApiError } from "../api.js";
import { applySession, currentUser } from "../session.js";
import {
  renderField, renderPasswordRules, enhancePasswordFields, passwordIsValid,
  formValues, showFieldErrors, clearFieldErrors, showFormMessage, whileSubmitting,
} from "../components/forms.js";
import { formatPhone } from "./account.js";

export const profilePage = {
  title: "Mes informations",
  access: "auth",

  render: () => {
    const user = currentUser();

    return `
      <section class="page-hero page-hero-compact">
        <div class="container">
          <nav class="breadcrumb" aria-label="Fil d'Ariane">
            <ol>
              <li><a href="#/mon-espace">Mon espace</a></li>
              <li aria-current="page">Mes informations</li>
            </ol>
          </nav>
          <h1>Mes informations</h1>
        </div>
      </section>

      <section class="section container profile-layout">
        <div class="auth-card">
          <h2>Informations personnelles</h2>
          <p class="field-help">Elles préremplissent vos prochaines commandes. Les commandes déjà passées ne sont pas modifiées.</p>
          <div id="profile-message"></div>
          <form id="profile-form" novalidate>
            <div class="field-row">
              ${renderField("lastName", "Nom", { autocomplete: "family-name", maxlength: 100, value: user.lastName })}
              ${renderField("firstName", "Prénom", { autocomplete: "given-name", maxlength: 100, value: user.firstName })}
            </div>
            <div class="field-row">
              ${renderField("phone", "Téléphone portable (GSM)", { type: "tel", autocomplete: "tel", inputmode: "tel", maxlength: 20, value: formatPhone(user.phone) })}
              ${renderField("email", "Adresse e-mail", { type: "email", autocomplete: "email", maxlength: 254, value: user.email, help: "Elle vous sert d'identifiant." })}
            </div>
            ${renderField("address", "Adresse (numéro et voie)", { autocomplete: "street-address", maxlength: 255, value: user.address })}
            <div class="field-row field-row-postal">
              ${renderField("postalCode", "Code postal", { autocomplete: "postal-code", inputmode: "numeric", maxlength: 5, value: user.postalCode })}
              ${renderField("city", "Ville", { autocomplete: "address-level2", maxlength: 100, value: user.city })}
            </div>
            <button class="button" type="submit">Enregistrer</button>
          </form>
        </div>

        <div class="auth-card">
          <h2>Mot de passe</h2>
          <div id="password-message"></div>
          <form id="password-form" novalidate>
            ${renderField("currentPassword", "Mot de passe actuel", { type: "password", autocomplete: "current-password" })}
            ${renderField("newPassword", "Nouveau mot de passe", { type: "password", autocomplete: "new-password" })}
            ${renderPasswordRules("newPassword")}
            ${renderField("newPasswordConfirm", "Confirmation du nouveau mot de passe", { type: "password", autocomplete: "new-password" })}
            <button class="button" type="submit">Changer mon mot de passe</button>
          </form>
        </div>
      </section>`;
  },

  mount(root) {
    const profileForm = root.querySelector("#profile-form");
    const profileMessage = root.querySelector("#profile-message");

    profileForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      showFormMessage(profileMessage, "");
      clearFieldErrors(profileForm);
      try {
        const session = await whileSubmitting(profileForm, () => api.put("account/profile.php", formValues(profileForm)));
        applySession(session);
        showFormMessage(profileMessage, "Vos informations ont été enregistrées.", { error: false });
      } catch (error) {
        if (error instanceof ApiError && error.status === 422 && showFieldErrors(profileForm, error.details.errors)) return;
        showFormMessage(profileMessage, error instanceof ApiError ? error.message : "L'enregistrement a échoué.");
      }
    });

    const passwordForm = root.querySelector("#password-form");
    const passwordMessage = root.querySelector("#password-message");
    enhancePasswordFields(passwordForm);

    const showPasswordErrors = (errors) => {
      clearFieldErrors(passwordForm);
      return showFieldErrors(passwordForm, errors);
    };

    passwordForm.addEventListener("submit", async (event) => {
      event.preventDefault();
      showFormMessage(passwordMessage, "");
      const { currentPassword, newPassword, newPasswordConfirm } = formValues(passwordForm);

      const errors = {};
      if (!currentPassword) errors.currentPassword = "Saisissez votre mot de passe actuel.";
      if (!passwordIsValid(newPassword)) errors.newPassword = "Le nouveau mot de passe ne respecte pas toutes les règles indiquées.";
      else if (newPassword !== newPasswordConfirm) errors.newPasswordConfirm = "Les deux mots de passe ne sont pas identiques.";
      if (showPasswordErrors(errors)) return;

      try {
        const result = await whileSubmitting(passwordForm, () => api.post("account/password.php", { currentPassword, newPassword }));
        applySession(result);
        passwordForm.reset();
        passwordForm.querySelectorAll("input").forEach((input) => input.dispatchEvent(new Event("input")));
        showFormMessage(passwordMessage, result.message, { error: false });
      } catch (error) {
        if (error instanceof ApiError && error.status === 422 && showPasswordErrors(error.details.errors)) return;
        showFormMessage(passwordMessage, error instanceof ApiError ? error.message : "Le changement de mot de passe a échoué.");
      }
    });
  },
};
