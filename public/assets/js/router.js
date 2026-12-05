/**
 * Routeur à base de fragments d'URL (#/chemin).
 *
 * Chaque page est un objet { title, render(params), mount?(root, params) } :
 *  - render renvoie le HTML de la page ;
 *  - mount (facultatif) branche les événements et charge les données.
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

export function navigate(path) {
  window.location.hash = `#${path}`;
}

export function currentPath() {
  const hash = window.location.hash;
  return hash.startsWith("#/") ? hash.slice(1) : "/";
}

function resolve(path) {
  for (const { regex, keys, page } of routes) {
    const match = path.match(regex);
    if (match) {
      const params = Object.fromEntries(keys.map((key, index) => [key, decodeURIComponent(match[index + 1])]));
      return { page, params };
    }
  }
  return { page: notFoundPage, params: {} };
}

async function render(outlet, onNavigate) {
  const path = currentPath();
  const { page, params } = resolve(path);

  const title = typeof page.title === "function" ? page.title(params) : page.title;
  document.title = `${title} | Vite & Gourmand`;
  outlet.innerHTML = page.render(params);
  onNavigate?.(path);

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

export function startRouter(outlet, onNavigate) {
  window.addEventListener("hashchange", () => {
    // Le lien d'évitement (#main) ne change pas de page
    if (window.location.hash === "" || window.location.hash.startsWith("#/")) {
      render(outlet, onNavigate);
    }
  });
  render(outlet, onNavigate);
}
