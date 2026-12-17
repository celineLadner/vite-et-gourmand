export const notFoundPage = {
  title: "Page introuvable",
  render: () => `
    <section class="container not-found">
      <span class="eyebrow">Erreur 404</span>
      <h1>Cette page s'est perdue en cuisine.</h1>
      <p>La page demandée n'existe pas ou a été déplacée.</p>
      <a class="button" href="#/">Retour à l'accueil</a>
    </section>`,
};
