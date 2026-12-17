/**
 * Point d'entrée de l'application (module ES).
 */
import { addRoute, setNotFound, startRouter, navigate, currentPath, refresh } from "./router.js";
import { currentUser, loadSession, logout, onSessionChange } from "./session.js";
import { initNavigation } from "./components/navigation.js";
import { loadOpeningHours } from "./components/footer.js";
import { showToast } from "./components/toast.js";
import { homePage } from "./pages/home.js";
import { legalNoticePage, termsPage } from "./pages/legal.js";
import { contactPage } from "./pages/contact.js";
import { menusPage } from "./pages/menus.js";
import { menuDetailPage } from "./pages/menu-detail.js";
import { loginPage } from "./pages/login.js";
import { registerPage } from "./pages/register.js";
import { forgotPasswordPage, resetPasswordPage } from "./pages/password.js";
import { accountPage } from "./pages/account.js";
import { orderPage, orderEditPage } from "./pages/order.js";
import { accountOrderPage } from "./pages/account-order.js";
import { profilePage } from "./pages/profile.js";
import { staffOrdersPage, staffOrderPage, staffOrderEditPage } from "./pages/staff/orders.js";
import { staffMenusPage, staffMenuFormPage } from "./pages/staff/menus.js";
import { staffDishesPage, staffDishFormPage } from "./pages/staff/dishes.js";
import { staffHoursPage } from "./pages/staff/hours.js";
import { staffReviewsPage } from "./pages/staff/reviews.js";
import { adminEmployeesPage } from "./pages/admin/employees.js";
import { adminStatsPage } from "./pages/admin/stats.js";
import { notFoundPage } from "./pages/not-found.js";

addRoute("/", homePage);
addRoute("/menus", menusPage);
addRoute("/menu/:slug", menuDetailPage);
addRoute("/connexion", loginPage);
addRoute("/inscription", registerPage);
addRoute("/mot-de-passe-oublie", forgotPasswordPage);
addRoute("/reinitialiser-mot-de-passe/:token", resetPasswordPage);
addRoute("/mon-espace", accountPage);
addRoute("/mon-espace/profil", profilePage);
addRoute("/mon-espace/commande/:id", accountOrderPage);
addRoute("/mon-espace/commande/:id/modifier", orderEditPage);
// Espace de gestion (employé et administrateur) : les routes « nouveau » sont déclarées avant « :id »
addRoute("/gestion/commandes", staffOrdersPage);
addRoute("/gestion/commandes/:id", staffOrderPage);
addRoute("/gestion/commandes/:id/modifier", staffOrderEditPage);
addRoute("/gestion/menus", staffMenusPage);
addRoute("/gestion/menus/nouveau", staffMenuFormPage);
addRoute("/gestion/menus/:id", staffMenuFormPage);
addRoute("/gestion/plats", staffDishesPage);
addRoute("/gestion/plats/nouveau", staffDishFormPage);
addRoute("/gestion/plats/:id", staffDishFormPage);
addRoute("/gestion/horaires", staffHoursPage);
addRoute("/gestion/avis", staffReviewsPage);
// Espace administrateur
addRoute("/administration/statistiques", adminStatsPage);
addRoute("/administration/employes", adminEmployeesPage);
addRoute("/commande", orderPage);
addRoute("/commande/:slug", orderPage);
addRoute("/contact", contactPage);
addRoute("/mentions-legales", legalNoticePage);
addRoute("/cgv", termsPage);
setNotFound(notFoundPage);

/**
 * Contrôle d'accès côté navigateur (confort d'utilisation uniquement :
 * l'API revérifie systématiquement les droits).
 */
function guard(page, fullPath) {
  const user = currentUser();
  if (!page.access) return null;
  if (page.access === "guest") return user ? "/mon-espace" : null;
  if (!user) return `/connexion?retour=${encodeURIComponent(fullPath.split("?")[0])}`;
  if (Array.isArray(page.access) && !page.access.includes(user.role)) return "/mon-espace";
  return null;
}

const navigation = initNavigation({
  async onLogout() {
    try {
      await logout();
      showToast("Vous êtes déconnecté. À bientôt !");
      if (currentPath() === "/") refresh(); else navigate("/");
    } catch {
      showToast("La déconnexion a échoué. Merci de réessayer.");
    }
  },
});

onSessionChange((user) => navigation.setUser(user));

// La session est lue avant le premier affichage pour éviter un « flash » de la mauvaise page
await loadSession();
startRouter(document.getElementById("main"), {
  onNavigate: (pathname) => navigation.update(pathname),
  guard,
});

loadOpeningHours();
document.getElementById("year").textContent = new Date().getFullYear();
