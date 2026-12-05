/**
 * Création de compte : nom, prénom, GSM, adresse e-mail, adresse postale et mot de passe sécurisé.
 * Le compte créé a toujours le rôle « utilisateur ».
 */
import { api, ApiError } from "../api.js";
import { applySession, safeReturnPath } from "../session.js";
import { navigate } from "../router.js";
import {
  renderField, renderPasswordRules, enhancePasswordFields, passwordIsValid,
  formValues, showFieldErrors, showFormMessage, whileSubmitting,
} from "../components/forms.js";
import { showToast } from "../components/toast.js";

/** Contrôles faits avant l'envoi, pour aider l'utilisateur (le serveur revérifie tout). */
function validate(values) {
  const errors = {};
  const required = {
    lastName: "Le nom est obligatoire.",
    firstName: "Le prénom est obligatoire.",
    phone: "Le numéro de téléphone est obligatoire.",
    email: "L'adresse e-mail est obligatoire.",
    address: "L'adresse est obligatoire.",
    postalCode: "Le code postal est obligatoire.",
    city: "La ville est obligatoire.",
  };
  for (const [name, message] of Object.entries(required)) {
    if (!values[name].trim()) errors[name] = message;
  }
  if (!errors.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(values.email.trim())) {
    errors.email = "L'adresse e-mail n'est pas valide (ex. prenom.nom@exemple.fr).";
  }
  if (!errors.phone && !/^0[1-9]\d{8}$/.test(values.phone.replace(/[\s.\-()]/g, "").replace(/^\+33/, "0"))) {
    errors.phone = "Le numéro de téléphone doit comporter 10 chiffres (ex. 06 12 34 56 78).";
  }
  if (!errors.postalCode && !/^\d{5}$/.test(values.postalCode.trim())) {
    errors.postalCode = "Le code postal doit comporter 5 chiffres.";
  }
  if (!passwordIsValid(values.password)) {
    errors.password = "Le mot de passe ne respecte pas toutes les règles indiquées.";
  } else if (values.password !== values.passwordConfirm) {
    errors.passwordConfirm = "Les deux mots de passe ne sont pas identiques.";
  }
  return errors;
}

export const registerPage = {
  title: "Créer un compte",
  access: "guest",
  render: ({ query }) => {
    const returnPath = safeReturnPath(query.get("retour"));
    const loginLink = returnPath ? `#/connexion?retour=${encodeURIComponent(returnPath)}` : "#/connexion";

    return `
      <section class="auth-page auth-page-wide container">
        <div class="auth-card">
          <span class="eyebrow">Mon compte</span>
          <h1>Créer un compte</h1>
          <p class="field-help">Tous les champs marqués d'un astérisque (<span aria-hidden="true">*</span><span class="visually-hidden">étoile</span>) sont obligatoires.</p>
          <div id="register-message"></div>

          <form id="register-form" novalidate>
            <fieldset>
              <legend>Vos coordonnées</legend>
              <div class="field-row">
                ${renderField("lastName", "Nom", { autocomplete: "family-name", maxlength: 100 })}
                ${renderField("firstName", "Prénom", { autocomplete: "given-name", maxlength: 100 })}
              </div>
              <div class="field-row">
                ${renderField("phone", "Téléphone portable (GSM)", { type: "tel", autocomplete: "tel", inputmode: "tel", maxlength: 20, help: "Ex. 06 12 34 56 78" })}
                ${renderField("email", "Adresse e-mail", { type: "email", autocomplete: "email", maxlength: 254, help: "Elle vous servira d'identifiant." })}
              </div>
            </fieldset>

            <fieldset>
              <legend>Votre adresse</legend>
              ${renderField("address", "Adresse (numéro et voie)", { autocomplete: "street-address", maxlength: 255 })}
              <div class="field-row field-row-postal">
                ${renderField("postalCode", "Code postal", { autocomplete: "postal-code", inputmode: "numeric", maxlength: 5 })}
                ${renderField("city", "Ville", { autocomplete: "address-level2", maxlength: 100 })}
              </div>
            </fieldset>

            <fieldset>
              <legend>Votre mot de passe</legend>
              ${renderField("password", "Mot de passe", { type: "password", autocomplete: "new-password" })}
              ${renderPasswordRules("password")}
              ${renderField("passwordConfirm", "Confirmation du mot de passe", { type: "password", autocomplete: "new-password" })}
            </fieldset>

            <p class="field-help">
              Vos données servent uniquement à gérer votre compte et vos commandes.
              Vous pouvez les consulter, les modifier ou demander leur suppression
              (<a href="#/mentions-legales">mentions légales et données personnelles</a>).
            </p>
            <button class="button button-large auth-submit" type="submit">Créer mon compte</button>
          </form>
          <p class="auth-switch">Déjà inscrit ? <a href="${loginLink}">Se connecter</a></p>
        </div>
      </section>`;
  },

  mount(root, { query }) {
    const form = root.querySelector("#register-form");
    const message = root.querySelector("#register-message");
    enhancePasswordFields(form);

    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      showFormMessage(message, "");
      const values = formValues(form);

      const errors = validate(values);
      if (showFieldErrors(form, errors)) return;

      const { passwordConfirm, ...payload } = values;
      try {
        const session = await whileSubmitting(form, () => api.post("auth/register.php", payload));
        applySession(session);
        showToast(`Bienvenue ${session.user.firstName} ! Votre compte est créé.`);
        navigate(safeReturnPath(query.get("retour")) ?? "/mon-espace", { replace: true });
      } catch (error) {
        if (error instanceof ApiError && error.status === 422 && showFieldErrors(form, error.details.errors)) {
          return;
        }
        showFormMessage(message, error instanceof ApiError ? error.message : "La création du compte a échoué. Merci de réessayer.");
      }
    });
  },
};
