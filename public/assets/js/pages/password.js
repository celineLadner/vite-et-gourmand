/**
 * Mot de passe oublié : demande d'un lien par e-mail, puis choix d'un nouveau mot de passe.
 */
import { api, ApiError } from "../api.js";
import {
  renderField, renderPasswordRules, enhancePasswordFields, passwordIsValid,
  formValues, showFieldErrors, showFormMessage, whileSubmitting, clearFieldErrors,
} from "../components/forms.js";
import { navigate } from "../router.js";
import { showToast } from "../components/toast.js";
import { renderStatus } from "../utils.js";

export const forgotPasswordPage = {
  title: "Mot de passe oublié",
  access: "guest",
  render: () => `
    <section class="auth-page container">
      <div class="auth-card">
        <span class="eyebrow">Mon compte</span>
        <h1>Mot de passe oublié</h1>
        <p>Indiquez l'adresse e-mail de votre compte : nous vous enverrons un lien pour choisir un nouveau mot de passe.</p>
        <div id="forgot-message"></div>
        <form id="forgot-form" novalidate>
          ${renderField("email", "Adresse e-mail", { type: "email", autocomplete: "email", maxlength: 254 })}
          <button class="button button-large auth-submit" type="submit">Recevoir le lien</button>
        </form>
        <p class="auth-switch"><a href="#/connexion">Retour à la connexion</a></p>
      </div>
    </section>`,

  mount(root) {
    const form = root.querySelector("#forgot-form");
    const message = root.querySelector("#forgot-message");

    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      clearFieldErrors(form);
      const { email } = formValues(form);
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())) {
        showFieldErrors(form, { email: "L'adresse e-mail n'est pas valide (ex. prenom.nom@exemple.fr)." });
        return;
      }

      try {
        const result = await whileSubmitting(form, () => api.post("auth/forgot-password.php", { email }));
        form.reset();
        showFormMessage(message, result.message, { error: false });
      } catch (error) {
        if (error instanceof ApiError && error.status === 422 && showFieldErrors(form, error.details.errors)) return;
        showFormMessage(message, error instanceof ApiError ? error.message : "La demande a échoué. Merci de réessayer.");
      }
    });
  },
};

export const resetPasswordPage = {
  title: "Nouveau mot de passe",
  render: () => `
    <section class="auth-page container">
      <div class="auth-card">
        <span class="eyebrow">Mon compte</span>
        <h1>Choisir un nouveau mot de passe</h1>
        <div id="reset-content">${renderStatus("Vérification du lien…")}</div>
      </div>
    </section>`,

  async mount(root, { token }) {
    const content = root.querySelector("#reset-content");

    try {
      await api.get(`auth/reset-password.php?token=${encodeURIComponent(token)}`);
    } catch (error) {
      content.innerHTML = `
        ${renderStatus(error instanceof ApiError ? error.message : "Le lien n'a pas pu être vérifié.", { error: true })}
        <p class="auth-switch"><a class="button" href="#/mot-de-passe-oublie">Faire une nouvelle demande</a></p>`;
      return;
    }

    content.innerHTML = `
      <div id="reset-message"></div>
      <form id="reset-form" novalidate>
        ${renderField("password", "Nouveau mot de passe", { type: "password", autocomplete: "new-password" })}
        ${renderPasswordRules("password")}
        ${renderField("passwordConfirm", "Confirmation du mot de passe", { type: "password", autocomplete: "new-password" })}
        <button class="button button-large auth-submit" type="submit">Enregistrer mon mot de passe</button>
      </form>`;

    const form = content.querySelector("#reset-form");
    const message = content.querySelector("#reset-message");
    enhancePasswordFields(form);

    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      const { password, passwordConfirm } = formValues(form);
      if (!passwordIsValid(password)) {
        showFieldErrors(form, { password: "Le mot de passe ne respecte pas toutes les règles indiquées." });
        return;
      }
      if (password !== passwordConfirm) {
        showFieldErrors(form, { passwordConfirm: "Les deux mots de passe ne sont pas identiques." });
        return;
      }
      clearFieldErrors(form);

      try {
        const result = await whileSubmitting(form, () => api.post("auth/reset-password.php", { token, password }));
        showToast(result.message);
        navigate("/connexion", { replace: true });
      } catch (error) {
        if (error instanceof ApiError && error.status === 422 && showFieldErrors(form, error.details.errors)) return;
        showFormMessage(message, error instanceof ApiError ? error.message : "Le changement de mot de passe a échoué.");
      }
    });
  },
};
