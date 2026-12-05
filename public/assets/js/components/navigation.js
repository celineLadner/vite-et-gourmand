/**
 * Navigation principale : menu repliable sur mobile et lien de la page active.
 */

export function initNavigation() {
  const toggle = document.querySelector(".nav-toggle");
  const nav = document.getElementById("main-nav");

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

  return {
    /** Met à jour aria-current sur le lien de la page affichée et referme le menu mobile. */
    update(path) {
      // Les sous-pages sont rattachées à leur rubrique (une fiche menu relève de « Nos menus »)
      const parents = { "/menu": "/menus" };
      const first = "/" + (path.split("/")[1] || "");
      const section = parents[first] ?? first;
      nav.querySelectorAll("a[data-route]").forEach((link) => {
        if (link.dataset.route === section) {
          link.setAttribute("aria-current", "page");
        } else {
          link.removeAttribute("aria-current");
        }
      });
      setOpen(false);
    },
  };
}
