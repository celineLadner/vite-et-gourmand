/**
 * Prise de contact avec le client, obligatoire avant qu'un employé modifie ou annule une commande
 * (mêmes règles que src/Order/StaffContact.php).
 */
import { renderRadioGroup } from "./forms.js";

export const REASON_MIN_LENGTH = 10;
export const REASON_MAX_LENGTH = 500;

export const CONTACT_MODES = [
  { value: "phone", label: "Par téléphone (GSM)", summary: "par téléphone" },
  { value: "email", label: "Par e-mail", summary: "par e-mail" },
];

/** Champs « mode de contact » et « motif » (le motif est transmis au client par e-mail). */
export function renderContactFields({ reasonLabel = "Motif", reasonHelp } = {}) {
  return `
    ${renderRadioGroup("contactMode", "Comment avez-vous contacté le client ?", CONTACT_MODES)}
    <div class="field">
      <label for="field-reason">${reasonLabel} <span class="required" aria-hidden="true">*</span></label>
      <p class="field-help" id="field-reason-help">${reasonHelp ?? `Il est envoyé au client par e-mail. Entre ${REASON_MIN_LENGTH} et ${REASON_MAX_LENGTH} caractères.`}</p>
      <textarea id="field-reason" name="reason" rows="3" maxlength="${REASON_MAX_LENGTH}" required aria-describedby="field-reason-help field-reason-error"></textarea>
      <p class="field-error" id="field-reason-error"></p>
    </div>`;
}

/** Erreurs de saisie des champs de contact (vérification avant envoi, le serveur revérifie). */
export function contactErrors(values) {
  const errors = {};
  if (!CONTACT_MODES.some((mode) => mode.value === values.contactMode)) {
    errors.contactMode = "Indiquez comment le client a été contacté.";
  }
  if ((values.reason ?? "").trim().length < REASON_MIN_LENGTH) {
    errors.reason = `Le motif doit contenir au moins ${REASON_MIN_LENGTH} caractères.`;
  }
  return errors;
}
