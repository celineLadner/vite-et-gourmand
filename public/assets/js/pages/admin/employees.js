/**
 * Espace administrateur : comptes employés (création, désactivation, réactivation).
 * Aucun compte administrateur ne peut être créé depuis l'application.
 */
import { api, ApiError } from "../../api.js";
import {
  renderField, renderPasswordRules, enhancePasswordFields, passwordIsValid,
  formValues, showFieldErrors, clearFieldErrors, showFormMessage, whileSubmitting,
} from "../../components/forms.js";
import { showToast } from "../../components/toast.js";
import { escapeHtml, renderStatus } from "../../utils.js";

const shortDate = new Intl.DateTimeFormat("fr-FR", { dateStyle: "short" });
import { renderStaffHero, askConfirmation } from "../staff/common.js";

function renderEmployeeRow(employee) {
  const name = `${employee.firstName} ${employee.lastName}`;
  return `
    <tr>
      <th scope="row">${escapeHtml(name)}</th>
      <td>${escapeHtml(employee.email)}</td>
      <td>${escapeHtml(shortDate.format(new Date(String(employee.createdAt).replace(" ", "T"))))}</td>
      <td>${employee.isActive ? '<span class="tag">Actif</span>' : '<span class="tag tag-muted">Désactivé</span>'}</td>
      <td>
        <button class="button button-small button-outline" type="button" data-employee="${employee.id}"
          data-name="${escapeHtml(name)}" data-active="${employee.isActive ? "0" : "1"}">
          ${employee.isActive ? "Désactiver" : "Réactiver"}<span class="visually-hidden"> le compte de ${escapeHtml(name)}</span>
        </button>
      </td>
    </tr>`;
}

export const adminEmployeesPage = {
  title: "Comptes employés",
  access: ["admin"],

  render: () => `
    ${renderStaffHero({ title: "Comptes employés", intro: "Créez le compte d'un nouvel employé ou désactivez celui d'un employé qui quitte l'entreprise." })}
    <section class="section container admin-layout">
      <div class="auth-card">
        <h2>Nouveau compte employé</h2>
        <p class="field-help">L'employé reçoit un e-mail l'informant de la création de son compte, <strong>sans le mot de passe</strong> :
          communiquez-le-lui de vive voix.</p>
        <div id="employee-message"></div>
        <form id="employee-form" novalidate>
          <div class="field-row">
            ${renderField("lastName", "Nom", { autocomplete: "off", maxlength: 100 })}
            ${renderField("firstName", "Prénom", { autocomplete: "off", maxlength: 100 })}
          </div>
          ${renderField("email", "Adresse e-mail (identifiant)", { type: "email", autocomplete: "off", maxlength: 254 })}
          ${renderField("password", "Mot de passe", { type: "password", autocomplete: "new-password" })}
          ${renderPasswordRules("password")}
          ${renderField("passwordConfirm", "Confirmation du mot de passe", { type: "password", autocomplete: "new-password" })}
          <button class="button button-accent" type="submit">Créer le compte</button>
        </form>
      </div>

      <section aria-labelledby="employees-title">
        <h2 id="employees-title">Employés</h2>
        <p class="field-help">Un compte désactivé ne peut plus se connecter ; s'il était connecté, son accès est coupé immédiatement.</p>
        <div id="employee-confirm"></div>
        <div id="employees-list">${renderStatus("Chargement des comptes…")}</div>
      </section>
    </section>`,

  async mount(root) {
    const list = root.querySelector("#employees-list");
    const confirm = root.querySelector("#employee-confirm");
    const form = root.querySelector("#employee-form");
    const message = root.querySelector("#employee-message");
    enhancePasswordFields(form);

    const load = async () => {
      try {
        const { employees } = await api.get("admin/employees.php");
        list.innerHTML = employees.length ? `
          <div class="table-wrapper" role="region" aria-labelledby="employees-title" tabindex="0">
            <table class="data-table data-table-compact">
              <caption class="visually-hidden">Comptes employés, les comptes actifs d'abord</caption>
              <thead><tr><th scope="col">Nom</th><th scope="col">E-mail</th><th scope="col">Créé le</th><th scope="col">Statut</th><th scope="col">Action</th></tr></thead>
              <tbody>${employees.map(renderEmployeeRow).join("")}</tbody>
            </table>
          </div>` : renderStatus("Aucun compte employé pour le moment.");
      } catch (error) {
        list.innerHTML = renderStatus(error instanceof ApiError ? error.message : "Les comptes n'ont pas pu être chargés.", { error: true });
      }
    };

    const setActive = async (button) => {
      try {
        const result = await api.put(`admin/employees.php?id=${button.dataset.employee}`, { active: button.dataset.active === "1" });
        showToast(result.message);
        await load();
        root.querySelector("#employees-title").setAttribute("tabindex", "-1");
        root.querySelector("#employees-title").focus();
      } catch (error) {
        showToast(error instanceof ApiError ? error.message : "Le changement n'a pas pu être enregistré.");
      }
    };

    list.addEventListener("click", (event) => {
      const button = event.target.closest("[data-employee]");
      if (!button) return;
      if (button.dataset.active === "1") {
        setActive(button);
        return;
      }
      // La désactivation coupe l'accès de l'employé : elle demande une confirmation
      askConfirmation(confirm, {
        message: `Désactiver le compte de ${button.dataset.name} ? Il ne pourra plus se connecter.`,
        confirmLabel: "Oui, désactiver",
        returnFocus: button,
        onConfirm: () => setActive(button),
      });
    });

    form.addEventListener("submit", async (event) => {
      event.preventDefault();
      showFormMessage(message, "");
      clearFieldErrors(form);
      const values = formValues(form);

      const errors = {};
      if (!values.lastName.trim()) errors.lastName = "Le nom est obligatoire.";
      if (!values.firstName.trim()) errors.firstName = "Le prénom est obligatoire.";
      if (!values.email.trim()) errors.email = "L'adresse e-mail est obligatoire.";
      if (!passwordIsValid(values.password)) errors.password = "Le mot de passe ne respecte pas toutes les règles indiquées.";
      else if (values.password !== values.passwordConfirm) errors.passwordConfirm = "Les deux mots de passe ne sont pas identiques.";
      if (showFieldErrors(form, errors)) return;

      const { passwordConfirm, ...payload } = values;
      try {
        const result = await whileSubmitting(form, () => api.post("admin/employees.php", payload));
        form.reset();
        form.querySelectorAll("input").forEach((input) => input.dispatchEvent(new Event("input")));
        showFormMessage(message, result.message, { error: false });
        await load();
      } catch (error) {
        if (error instanceof ApiError && error.status === 422 && showFieldErrors(form, error.details.errors)) return;
        showFormMessage(message, error instanceof ApiError ? error.message : "Le compte n'a pas pu être créé.");
      }
    });

    await load();
  },
};
