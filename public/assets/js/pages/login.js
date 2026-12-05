/**
 * Connexion par adresse e-mail et mot de passe.
 * Après connexion, l'utilisateur revient sur la page qu'il voulait ouvrir (paramètre « retour »).
 */
import { api, ApiError } from "../api.js";
import { applySession, safeReturnPath } from "../session.js";
import { navigate } from "../router.js";
import { renderField, enhancePasswordFields, formValues, showFormMessage, whileSubmitting, clearFieldErrors } from "../components/forms.js";
import { showToast } from "../components/toast.js";
import { escapeHtml } from "../utils.js";

export const loginPage = {
  title: "Connexion",
  access: "guest",
  render: ({ query }) => {
    const returnPath = safeReturnPath(query.get("retour"));
    const registerLink = returnPath ? `#/inscription?retour=${encodeURIComponent(returnPath)}` : "#/inscription";

    return `
      <section class="auth-page container">
        <div class="auth-card">
          <span class="eyebrow">Mon compte</span>
          <h1>Connexion</h1>
          ${returnPath ? '<p class="notice">Connectez-vous pour continuer. Vous n\'avez pas encore de compte ? Il ne faut qu\'une minute pour le créer.</p>' : ""}
          <div id="login-message"></div>
          <form id="login-form" novalidate>
            ${renderField("email", "Adresse e-mail", { type: "email", autocomplete: "email", maxlength: 254 })}
            ${renderField("password", "Mot de passe", { type: "password", autocomplete: "current-password" })}
            <p class="auth-forgot"><a href="#/mot-de-passe-oublie">Mot de passe oublié ?</a></p>
            <button class="button button-large auth-submit" type="submit">Se connecter</button>
          </form>
        </div>
        <aside class="auth-aside" aria-labelledby="register-title">
          <h2 id="register-title">Pas encore de compte ?</h2>
          <p>Créez votre compte pour commander nos menus, suivre vos commandes et donner votre avis.</p>
          <a class="button button-outline" href="${escapeHtml(registerLink)}">Créer un compte</a>
        </aside>
      </section>`;
  },

  mount(root, { query }) {
    const form = root.querySelector("#login-form");
    const message = root.querySelector("#login-message");
    enhancePasswordFields(form);

    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      clearFieldErrors(form);
      const { email, password } = formValues(form);

      if (!email.trim() || !password) {
        showFormMessage(message, "Merci de renseigner votre adresse e-mail et votre mot de passe.");
        form.elements[email.trim() ? "password" : "email"].focus();
        return;
      }

      try {
        const session = await whileSubmitting(form, () => api.post("auth/login.php", { email, password }));
        applySession(session);
        showToast(`Bonjour ${session.user.firstName}, vous êtes connecté.`);
        navigate(safeReturnPath(query.get("retour")) ?? "/mon-espace", { replace: true });
      } catch (error) {
        form.elements.password.value = "";
        showFormMessage(message, error instanceof ApiError ? error.message : "La connexion a échoué. Merci de réessayer.");
        form.elements.password.focus();
      }
    });
  },
};
