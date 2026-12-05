/**
 * Notification temporaire (ex. « Vous êtes déconnecté »), annoncée aux lecteurs d'écran.
 */
let toast = null;
let timer = null;

export function showToast(message) {
  if (!toast) {
    toast = document.createElement("div");
    toast.className = "toast";
    toast.setAttribute("role", "status");
    document.body.append(toast);
  }
  toast.textContent = message;
  // Laisse au navigateur le temps d'afficher l'élément avant l'animation
  requestAnimationFrame(() => toast.classList.add("is-visible"));
  clearTimeout(timer);
  timer = setTimeout(() => toast.classList.remove("is-visible"), 4000);
}
