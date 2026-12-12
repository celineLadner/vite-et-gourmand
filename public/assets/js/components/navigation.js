/**
 * Navigation principale : menu repliable sur mobile, lien de la page active
 * et zone « compte » adaptée à l'utilisateur connecté.
 */
import { escapeHtml } from "../utils.js";

/** Les sous-pages sont rattachées à leur rubrique (une fiche menu relève de « Nos menus »). */
const PARENTS = {
  "/menu": "/menus",
  "/commande": "/menus",
  "/gestion": "/mon-espace",
  "/administration": "/mon-espace",
  "/inscription": "/connexion",
  "/mot-de-passe-oublie": "/connexion",
  "/reinitialiser-mot-de-passe": "/connexion",
};

export function initNavigation({ onLogout }) {
  const toggle = document.querySelector(".nav-toggle");
  const nav = document.getElementById("main-nav");
  const accountItem = document.getElementById("nav-account-item");
  let currentPathname = "/";

  const setOpen = (open) => {
    toggle.setAttribute("aria-expanded", String(open));
    toggle.querySelector(".nav-toggle-label").textContent = open ? "Fermer" : "Menu";
    nav.classList.toggle("is-open", open);
  };

  toggle.addEventListener("click", () => setOpen(toggle.getAttribute("aria-expanded") !== "true"));

  // Touche Échap : referme le menu et rend le focus au bouton
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && toggle.getAttribute("aria-expanded") === "true") {
      setOpen(false);
      toggle.focus();
    }
  });

  accountItem.addEventListener("click", (event) => {
    if (event.target.closest(".nav-logout")) onLogout();
  });

  const markCurrent = () => {
    const first = "/" + (currentPathname.split("/")[1] || "");
    const section = PARENTS[first] ?? first;
    nav.querySelectorAll("a[data-route]").forEach((link) => {
      if (link.dataset.route === section) {
        link.setAttribute("aria-current", "page");
      } else {
        link.removeAttribute("aria-current");
      }
    });
  };

  return {
    /** Met à jour aria-current sur le lien de la page affichée et referme le menu mobile. */
    update(pathname) {
      currentPathname = pathname;
      markCurrent();
      setOpen(false);
    },

    /** Affiche « Connexion » ou « Mon espace » + « Déconnexion » selon la session. */
    setUser(user) {
      accountItem.innerHTML = user
        ? `<a class="nav-account" href="#/mon-espace" data-route="/mon-espace">
             <span class="visually-hidden">Mon espace, connecté en tant que </span>${escapeHtml(user.firstName)}
           </a>
           <button class="nav-logout" type="button">Déconnexion</button>`
        : `<a class="nav-account" href="#/connexion" data-route="/connexion">Connexion</a>`;
      markCurrent();
    },
  };
}
