/**
 * Pied de page : horaires d'ouverture (du lundi au dimanche) chargés depuis l'API.
 */
import { api } from "../api.js";
import { escapeHtml, formatTime } from "../utils.js";

export async function loadOpeningHours() {
  const list = document.getElementById("opening-hours");
  try {
    const { hours } = await api.get("hours.php");
    list.innerHTML = hours.map((day) => `
      <div>
        <dt>${escapeHtml(day.label)}</dt>
        <dd>${day.closed ? "Fermé" : `${formatTime(day.opensAt)} – ${formatTime(day.closesAt)}`}</dd>
      </div>`).join("");
  } catch {
    list.innerHTML = "<div><dt>Horaires</dt><dd>Indisponibles pour le moment</dd></div>";
  }
}
