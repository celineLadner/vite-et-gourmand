/**
 * Page d'accueil : présentation de l'entreprise, professionnalisme de l'équipe,
 * avis clients validés.
 */
import { api } from "../api.js";
import { escapeHtml, renderStars, renderStatus } from "../utils.js";

export const homePage = {
  title: "Traiteur à Bordeaux depuis 25 ans",

  render: () => `
    <section class="hero" aria-labelledby="hero-title">
      <div class="container">
        <span class="eyebrow">Traiteur · Bordeaux</span>
        <h1 id="hero-title">Les belles occasions ont <em>meilleur goût.</em></h1>
        <p>Des menus faits maison et de saison, préparés avec générosité pour vos repas de fête, vos événements et tous les moments qui comptent.</p>
        <div class="hero-actions">
          <a class="button button-accent" href="#/menus">Découvrir nos menus</a>
          <a class="button button-outline" href="#/contact">Parler de votre événement</a>
        </div>
      </div>
    </section>

    <div class="container">
      <ul class="commitments" aria-label="Nos engagements">
        <li>Produits frais et de saison</li>
        <li>Cuisine faite maison à Bordeaux</li>
        <li>Livraison à Bordeaux et alentours</li>
      </ul>
    </div>

    <section class="section" aria-labelledby="about-title">
      <div class="container about">
        <div class="about-visual">
          <img src="https://images.unsplash.com/photo-1556911220-bff31c812dba?auto=format&fit=crop&w=1000&q=75"
               alt="Préparation de plats frais dans une cuisine professionnelle" width="1000" height="750" loading="lazy">
          <p class="about-badge"><span><strong>25</strong>ans de gourmandise</span></p>
        </div>
        <div>
          <span class="eyebrow">Julie &amp; José</span>
          <h2 id="about-title">Une histoire de famille et de bons petits plats.</h2>
          <p>Depuis 25 ans, Vite &amp; Gourmand cuisine à Bordeaux avec la même envie : rassembler les gens autour d'une table généreuse. Repas de Noël, déjeuner de Pâques, anniversaire ou événement d'entreprise : nous imaginons le menu qui vous ressemble.</p>
          <p>Nos menus évoluent au fil des saisons et des arrivages, et chaque plat est préparé dans notre cuisine, le jour même ou la veille de votre prestation.</p>
          <p class="signature">À bientôt autour de la table !</p>
        </div>
      </div>
    </section>

    <section class="section team-section" aria-labelledby="team-title">
      <div class="container">
        <div class="section-heading">
          <div>
            <span class="eyebrow">Une équipe de professionnels</span>
            <h2 id="team-title">Le savoir-faire au service de vos invités.</h2>
          </div>
        </div>
        <dl class="key-figures">
          <div><dt>années d'expérience</dt><dd>25</dd></div>
          <div><dt>menus de saison</dt><dd>7</dd></div>
          <div><dt>produits locaux</dt><dd>80 %</dd></div>
          <div><dt>prestations livrées à l'heure</dt><dd>98 %</dd></div>
        </dl>
        <div class="grid grid-3">
          <article class="card feature-card">
            <h3 data-icon="✦">Une cuisine maîtrisée</h3>
            <p>Julie et José, cuisiniers de métier, conçoivent chaque menu et encadrent une équipe formée aux règles d'hygiène alimentaire (méthode HACCP).</p>
          </article>
          <article class="card feature-card">
            <h3 data-icon="◷">Une logistique fiable</h3>
            <p>Notre équipe de livraison respecte la chaîne du froid et le créneau convenu. Vous suivez chaque étape de votre commande depuis votre espace.</p>
          </article>
          <article class="card feature-card">
            <h3 data-icon="♡">Un accompagnement attentif</h3>
            <p>Allergies, régimes particuliers, nombre d'invités : nous vous conseillons pour que chacun profite du repas en toute sérénité.</p>
          </article>
        </div>
      </div>
    </section>

    <section class="section" aria-labelledby="steps-title">
      <div class="container">
        <span class="eyebrow">Tout simplement</span>
        <h2 id="steps-title">De votre idée au dernier toast.</h2>
        <ol class="grid grid-3 steps-list">
          <li class="card"><span class="step-number" aria-hidden="true">01</span><h3>Vous choisissez</h3><p>Parcourez nos menus, filtrez selon vos envies et votre budget, puis commandez en ligne.</p></li>
          <li class="card"><span class="step-number" aria-hidden="true">02</span><h3>Nous préparons</h3><p>Notre équipe valide votre commande puis cuisine avec des produits frais et de saison.</p></li>
          <li class="card"><span class="step-number" aria-hidden="true">03</span><h3>Vous profitez</h3><p>Nous livrons à l'heure convenue, à Bordeaux et dans ses environs.</p></li>
        </ol>
      </div>
    </section>

    <section class="section" aria-labelledby="reviews-title">
      <div class="container">
        <div class="section-heading">
          <div>
            <span class="eyebrow">Ils nous ont fait confiance</span>
            <h2 id="reviews-title">L'avis de nos clients.</h2>
          </div>
        </div>
        <div id="reviews" class="grid grid-3" aria-live="polite">${renderStatus("Chargement des avis…")}</div>
      </div>
    </section>

    <div class="container">
      <section class="cta-banner" aria-labelledby="cta-title">
        <div>
          <span class="eyebrow">Et si on se régalait ?</span>
          <h2 id="cta-title">Votre prochaine belle occasion commence ici.</h2>
          <p>Repas de famille, grand événement ou simple envie de bien manger.</p>
        </div>
        <a class="button" href="#/menus">Trouver mon menu</a>
      </section>
    </div>`,

  async mount(root) {
    const container = root.querySelector("#reviews");
    try {
      const { reviews } = await api.get("reviews.php");
      container.innerHTML = reviews.length
        ? reviews.slice(0, 3).map(renderReview).join("")
        : renderStatus("Les avis de nos clients apparaîtront bientôt ici.");
    } catch {
      container.innerHTML = renderStatus("Les avis n'ont pas pu être chargés.", { error: true });
    }
  },
};

function renderReview(review) {
  return `
    <figure class="card review-card">
      ${renderStars(review.rating)}
      <blockquote><p>« ${escapeHtml(review.comment)} »</p></blockquote>
      <figcaption><strong>${escapeHtml(review.author)}</strong>Menu ${escapeHtml(review.menu)}</figcaption>
    </figure>`;
}
