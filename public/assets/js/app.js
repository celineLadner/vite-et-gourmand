/**
 * Point d'entrée de l'application (module ES).
 */
import { addRoute, setNotFound, startRouter } from "./router.js";
import { initNavigation } from "./components/navigation.js";
import { loadOpeningHours } from "./components/footer.js";
import { homePage } from "./pages/home.js";
import { legalNoticePage, termsPage } from "./pages/legal.js";
import { menusPage } from "./pages/menus.js";
import { menuDetailPage } from "./pages/menu-detail.js";
import { notFoundPage } from "./pages/not-found.js";

addRoute("/", homePage);
addRoute("/menus", menusPage);
addRoute("/menu/:slug", menuDetailPage);
addRoute("/mentions-legales", legalNoticePage);
addRoute("/cgv", termsPage);
setNotFound(notFoundPage);

const navigation = initNavigation();
startRouter(document.getElementById("main"), (path) => navigation.update(path));

loadOpeningHours();
document.getElementById("year").textContent = new Date().getFullYear();
