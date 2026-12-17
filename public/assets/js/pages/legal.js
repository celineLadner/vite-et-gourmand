/**
 * Mentions légales (avec la politique de données personnelles) et conditions générales de vente.
 * Contenu de démonstration : entreprise fictive issue du sujet d'évaluation.
 */

const demoNotice = `<p class="notice"><strong>Site de démonstration.</strong> Vite &amp; Gourmand est une entreprise fictive créée pour une évaluation de formation. Les informations ci-dessous sont des exemples et ne désignent aucune entreprise réelle.</p>`;

export const legalNoticePage = {
  title: "Mentions légales",
  render: () => `
    <section class="page-hero">
      <div class="container">
        <span class="eyebrow">Informations légales</span>
        <h1>Mentions légales</h1>
        <p>Éditeur du site, hébergement et protection de vos données personnelles.</p>
      </div>
    </section>
    <article class="container prose">
      ${demoNotice}

      <h2>Éditeur du site</h2>
      <p>Vite &amp; Gourmand, SARL au capital de 10 000 €<br>
      12 quai des Chartrons, 33000 Bordeaux<br>
      SIRET : 000 000 000 00000 (fictif) · RCS Bordeaux<br>
      Téléphone : 05 56 00 00 00 · Courriel : contact@vite-gourmand.test</p>

      <h2>Directeur de la publication</h2>
      <p>José Martinez, cogérant.</p>

      <h2>Hébergement</h2>
      <p>alwaysdata SAS, 91 rue du Faubourg Saint-Honoré, 75008 Paris, France (alwaysdata.com).</p>

      <h2>Protection des données personnelles (RGPD)</h2>
      <p><strong>Responsable du traitement :</strong> Vite &amp; Gourmand, joignable à l'adresse ci-dessus.</p>
      <p><strong>Données collectées :</strong> nom, prénom, adresse électronique, numéro de téléphone, adresse postale, informations de commande (date, lieu et heure de livraison, nombre de convives), avis et messages de contact, adresse IP lors d'une connexion ou de l'envoi d'un message (protection contre les abus).</p>
      <p><strong>Finalités et bases légales :</strong> gestion de votre compte et de vos commandes (exécution du contrat), réponse à vos demandes de contact (intérêt légitime), obligations comptables (obligation légale).</p>
      <p><strong>Destinataires :</strong> uniquement l'équipe de Vite &amp; Gourmand, dans la limite de ses missions. Aucune donnée n'est vendue ni transmise à des fins publicitaires. Les statistiques de vente ne contiennent aucune donnée personnelle.</p>
      <p><strong>Calcul des frais de livraison :</strong> lors d'une commande, l'adresse de livraison (sans votre nom ni vos coordonnées) est transmise au service public de géocodage et de calcul d'itinéraire de l'IGN (Géoplateforme) afin de déterminer la distance depuis nos cuisines.</p>
      <p><strong>Durées de conservation :</strong> données de compte jusqu'à sa suppression ou après 3 ans d'inactivité ; factures 10 ans (obligation légale) ; messages de contact 1 an.</p>
      <p><strong>Vos droits :</strong> accès, rectification, effacement, limitation, opposition et portabilité. Vous pouvez modifier vos informations depuis votre espace ou nous écrire via la page Contact. En cas de difficulté, vous pouvez saisir la CNIL (cnil.fr).</p>
      <p>Les avis publiés n'affichent que votre prénom et l'initiale de votre nom.</p>

      <h2>Cookies</h2>
      <p>Le site utilise uniquement un cookie de session, strictement nécessaire à la connexion à votre compte. Il ne nécessite pas votre consentement et disparaît à la fermeture de la session. Aucun cookie publicitaire ni outil de mesure d'audience n'est utilisé, et les polices de caractères sont hébergées sur notre propre serveur.</p>

      <h2>Propriété intellectuelle</h2>
      <p>Les textes et la charte graphique du site sont la propriété de Vite &amp; Gourmand. Les photographies proviennent de la banque d'images Unsplash (licence Unsplash).</p>
    </article>`,
};

export const termsPage = {
  title: "Conditions générales de vente",
  render: () => `
    <section class="page-hero">
      <div class="container">
        <span class="eyebrow">Avant de passer commande</span>
        <h1>Conditions générales de vente</h1>
        <p>Nos règles de commande, de livraison et de prêt de matériel.</p>
      </div>
    </section>
    <article class="container prose">
      ${demoNotice}

      <h2>Article 1 : Objet</h2>
      <p>Les présentes conditions régissent les ventes de prestations de traiteur conclues sur le site Vite &amp; Gourmand. Toute commande implique leur acceptation.</p>

      <h2>Article 2 : Commande</h2>
      <p>La commande nécessite un compte client. Chaque menu précise un nombre minimum de personnes, un délai minimum de commande et ses conditions particulières (conservation, allergènes), affichés avant validation. La commande est ferme après son acceptation par notre équipe ; elle reste soumise au stock disponible du menu.</p>

      <h2>Article 3 : Prix</h2>
      <p>Les prix sont indiqués en euros toutes taxes comprises. Le prix affiché correspond au nombre minimum de personnes du menu ; chaque personne supplémentaire est facturée au même tarif par personne. Une remise de 10 % sur le prix du menu est accordée pour toute commande comptant au moins 5 personnes de plus que le minimum indiqué.</p>

      <h2>Article 4 : Livraison</h2>
      <p>La livraison est offerte dans la ville de Bordeaux. En dehors de Bordeaux, elle est facturée 5 € majorés de 0,59 € par kilomètre parcouru. Le détail du prix (menu, remise, livraison) est affiché avant la validation de la commande.</p>

      <h2>Article 5 : Modification et annulation</h2>
      <p>Tant que la commande n'a pas été acceptée par notre équipe, le client peut la modifier (sauf le choix du menu) ou l'annuler gratuitement depuis son espace. Une fois acceptée, toute modification ou annulation se fait après échange avec notre équipe, par téléphone ou par courriel.</p>

      <h2>Article 6 : Prêt de matériel</h2>
      <p>Certaines prestations incluent le prêt de matériel (vaisselle, plats de service, réchauds). Le client s'engage à le restituer en bon état <strong>dans un délai de 10 jours ouvrés</strong> après la livraison, en prenant contact avec notre équipe. À défaut de restitution dans ce délai, <strong>des frais de 600 €</strong> seront facturés au client.</p>

      <h2>Article 7 : Allergènes et conservation</h2>
      <p>Les allergènes de chaque plat sont indiqués sur la fiche du menu. Le client doit signaler toute allergie avant la commande. Les conditions de conservation précisées pour chaque menu doivent être respectées ; Vite &amp; Gourmand ne saurait être tenu responsable d'un défaut de conservation après la livraison.</p>

      <h2>Article 8 : Avis</h2>
      <p>Une fois la commande terminée, le client peut déposer un avis (note de 1 à 5 et commentaire). Les avis sont publiés après vérification par notre équipe.</p>

      <h2>Article 9 : Litiges</h2>
      <p>Les présentes conditions sont soumises au droit français. En cas de litige, le client peut recourir gratuitement à un médiateur de la consommation avant toute action judiciaire.</p>
    </article>`,
};
