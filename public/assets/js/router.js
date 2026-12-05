/**
 * Routeur à base de fragments d'URL (#/chemin?parametre=valeur).
 *
 * Chaque page est un objet { title, render(params), mount?(root, params), access? } :
 *  - render renvoie le HTML de la page ;
 *  - mount (facultatif) branche les événements et charge les données ;
 *  - access (facultatif) : "guest" (visiteurs uniquement), "auth" (utilisateur connecté)
 *    ou une liste de rôles autorisés, ex. ["employee", "admin"].
 * params contient les segments ":nom" du chemin et query (URLSearchParams).
 * Les ancres classiques (#main du lien d'évitement) ne déclenchent pas le routeur.
 */

const routes = [];
let notFoundPage = null;
let isFirstRender = true;

/** Déclare une route. Les segments ":nom" deviennent des paramètres. */
export function addRoute(pattern, page) {
  const keys = [];
  const regex = new RegExp(
    "^" + pattern.replace(/:([a-z]+)/gi, (_, key) => {
      keys.push(key);
      return "([^/]+)";
    }) + "/?$"
  );
  routes.push({ regex, keys, page });
}

export function setNotFound(page) {
  notFoundPage = page;
}

export function navigate(path, { replace = false } = {}) {
  if (replace) {
    window.location.replace(`#${path}`);
  } else {
    window.location.hash = `#${path}`;
  }
}

/** Chemin complet de la page affichée, paramètres compris (ex. "/connexion?retour=/menus"). */
export function currentPath() {
  const hash = window.location.hash;
  return hash.startsWith("#/") ? hash.slice(1) : "/";
}

/** Réaffiche la page courante (ex. après une connexion ou une déconnexion). */
export function refresh() {
  window.dispatchEvent(new HashChangeEvent("hashchange"));
}

function resolve(pathname) {
  for (const { regex, keys, page } of routes) {
    const match = pathname.match(regex);
    if (match) {
      const params = Object.fromEntries(keys.map((key, index) => [key, decodeURIComponent(match[index + 1])]));
      return { page, params };
    }
  }
  return { page: notFoundPage, params: {} };
}

async function render(outlet, { onNavigate, guard }) {
  const fullPath = currentPath();
  const [pathname, search = ""] = fullPath.split("?");
  const { page, params } = resolve(pathname);
  params.query = new URLSearchParams(search);

  // Contrôle d'accès : redirection sans ajouter d'entrée à l'historique
  const redirect = guard?.(page, fullPath);
  if (redirect) {
    navigate(redirect, { replace: true });
    return;
  }

  const title = typeof page.title === "function" ? page.title(params) : page.title;
  document.title = `${title} | Vite & Gourmand`;
  outlet.innerHTML = page.render(params);
  onNavigate?.(pathname);

  // Accessibilité : après un changement de page, le focus est placé sur le titre
  // pour que les lecteurs d'écran annoncent la nouvelle page.
  if (!isFirstRender) {
    window.scrollTo(0, 0);
    const heading = outlet.querySelector("h1");
    if (heading) {
      heading.setAttribute("tabindex", "-1");
      heading.focus({ preventScroll: true });
    }
  }
  isFirstRender = false;

  await page.mount?.(outlet, params);
}

export function startRouter(outlet, options = {}) {
  window.addEventListener("hashchange", () => {
    // Le lien d'évitement (#main) ne change pas de page
    if (window.location.hash === "" || window.location.hash.startsWith("#/")) {
      render(outlet, options);
    }
  });
  render(outlet, options);
}
