# Déploiement en production

Le site est publié sur **alwaysdata** (offre gratuite), sans Docker : Docker sert uniquement à l'environnement de développement. La base NoSQL des statistiques est hébergée sur **MongoDB Atlas** (offre gratuite M0).

Dans cette procédure, `<compte>` désigne le nom du compte alwaysdata. Les intitulés des menus des interfaces d'alwaysdata et d'Atlas peuvent légèrement varier.

## 1. Architecture

| Élément | Développement (Docker) | Production |
|---|---|---|
| Site PHP + Apache | conteneur `web` | site PHP alwaysdata, racine `public/` |
| MariaDB | conteneur `db` | base MariaDB alwaysdata (`mysql-<compte>.alwaysdata.net`) |
| Service de statistiques (Node.js) | conteneur `stats` | site Node.js alwaysdata publié sous `/stats-api` |
| MongoDB | conteneur `mongo` | MongoDB Atlas (cluster M0) |
| Courriels | Mailpit (aucun envoi réel) | serveur SMTP alwaysdata |
| HTTPS | non | certificat fourni par alwaysdata, HTTPS forcé |

L'offre gratuite d'alwaysdata n'autorise pas les « services » (programmes privés au compte). Le service de statistiques est donc publié comme un **site Node.js**, à l'adresse `https://<compte>.alwaysdata.net/stats-api`. Il est joignable depuis Internet mais protégé :

- toutes les routes, sauf `/health`, exigent le jeton `STATS_TOKEN` (64 caractères aléatoires, comparaison en temps constant) ;
- les échanges sont chiffrés (HTTPS) ;
- le service ne stocke aucune donnée personnelle (ni nom, ni adresse, ni e-mail).

MongoDB n'accepte que des connexions chiffrées et authentifiées, depuis les adresses IP autorisées.

## 2. Prérequis

- Un compte alwaysdata avec accès SSH, PHP 8.2 ou plus récent (8.3 recommandé) et Node.js 22 ou plus récent.
- Un compte MongoDB Atlas.
- Le dépôt GitHub du projet. S'il est privé, une clé SSH de déploiement est à ajouter au dépôt.

Toutes les valeurs secrètes (mots de passe, jeton, chaîne de connexion) sont saisies **uniquement dans le fichier `.env` du serveur**, jamais dans le dépôt.

## 3. MongoDB Atlas

1. Créer un projet, puis un cluster **M0 (gratuit)** dans une région européenne.
2. **Database Access** : créer un utilisateur (mot de passe généré, long) avec le seul rôle `readWrite` sur la base `vite_gourmand_stats`.
3. **Network Access** : autoriser les adresses IP sortantes d'alwaysdata, au format `x.x.x.x/32`. Il y en a **deux** :
   - celle du serveur SSH (pour les essais en ligne de commande) : en SSH, `curl -4 https://ifconfig.me` ;
   - celle des serveurs qui exécutent les sites, **différente** : c'est elle qu'utilise le service de statistiques. Pour la connaître, donner temporairement au site Node.js (section 8) la commande
     `node -e "fetch('https://api.ipify.org').then(r=>r.text()).then(ip=>console.log('IP sortante : '+ip))"`,
     appeler une fois son adresse, puis lire `grep "IP sortante" ~/admin/logs/sites/<année>/sites-<date>.log`. Remettre ensuite la vraie commande.
   - Une adresse manquante se reconnaît dans les journaux du site : `SSL alert number 80` (Atlas coupe la connexion chiffrée).
   - Si l'adresse change (changement de serveur par l'hébergeur), les statistiques deviennent indisponibles : il suffit d'ajouter la nouvelle adresse.
   - Autoriser `0.0.0.0/0` fonctionne aussi, mais la base n'est alors protégée que par l'utilisateur et le mot de passe : à éviter.
4. **Connect > Drivers** : copier la chaîne de connexion `mongodb+srv://…` et y remplacer le mot de passe. Elle servira pour `MONGO_URI`.

## 4. alwaysdata : configuration du compte

1. **Environnement** : choisir PHP 8.3 et Node.js 22 (versions par défaut du compte).
2. **Bases de données > MySQL** : créer une base, par exemple `<compte>_vitegourmand`, et un utilisateur dédié qui n'a des droits que sur cette base.
3. **Adresses e-mail** : créer l'adresse d'envoi, par exemple `contact@<compte>.alwaysdata.net`, avec un mot de passe long. C'est l'expéditeur des courriels du site et le compte SMTP.

## 5. Récupération du code (SSH)

```bash
ssh <compte>@ssh-<compte>.alwaysdata.net
git clone https://github.com/<utilisateur>/<depot>.git vite-gourmand
cd vite-gourmand
composer install --no-dev --optimize-autoloader
(cd stats-service && npm ci --omit=dev)
```

`composer install` vérifie au passage que les extensions PHP nécessaires sont présentes (curl, fileinfo, mbstring, openssl, pdo_mysql).

## 6. Fichier `.env` de production

```bash
cp .env.example .env
chmod 600 .env
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'   # génère le jeton STATS_TOKEN
nano .env
```

Valeurs à renseigner (les autres lignes de `.env.example` peuvent rester telles quelles) :

```ini
APP_ENV=production
APP_URL=https://<compte>.alwaysdata.net

DB_HOST=mysql-<compte>.alwaysdata.net
DB_PORT=3306
DB_NAME=<compte>_vitegourmand
DB_USER=<utilisateur MariaDB>
DB_PASSWORD=<mot de passe MariaDB>

MONGO_URI=mongodb+srv://<utilisateur>:<mot_de_passe>@<cluster>.mongodb.net/?retryWrites=true&w=majority
STATS_TOKEN=<jeton généré ci-dessus>
STATS_BASE_PATH=/stats-api
STATS_URL=https://<compte>.alwaysdata.net/stats-api

MAIL_HOST=smtp-<compte>.alwaysdata.net
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=contact@<compte>.alwaysdata.net
MAIL_PASSWORD=<mot de passe de l'adresse e-mail>
MAIL_FROM_ADDRESS=contact@<compte>.alwaysdata.net
CONTACT_EMAIL=contact@<compte>.alwaysdata.net
```

Le fichier `.env` est hors de la racine web (`public/`). Le fichier `.htaccess` placé à la racine du projet bloque de toute façon tout accès si la racine du site était mal configurée.

## 7. Création de la base de données

```bash
mysql -h mysql-<compte>.alwaysdata.net -u <utilisateur> -p <compte>_vitegourmand < database/01_schema.sql
mysql -h mysql-<compte>.alwaysdata.net -u <utilisateur> -p <compte>_vitegourmand < database/02_seed.sql
```

Le jeu de données de démonstration est importé volontairement : le site est une démonstration (projet de formation), et les correcteurs doivent pouvoir tester chaque espace.

> `01_schema.sql` supprime puis recrée toutes les tables : à ne jamais relancer sur une base en service.

## 8. Service de statistiques

**Web > Sites** : ajouter un site.

| Champ | Valeur |
|---|---|
| Adresses | `<compte>.alwaysdata.net/stats-api` |
| Type | **Node.js** |
| Commande | `node --env-file=/home/<compte>/vite-gourmand/.env server.js` |
| Répertoire de travail | `vite-gourmand/stats-service` |
| Environnement | vide |
| Version de Node.js | version par défaut |

Onglet **SSL** : cocher **Forcer HTTPS**.

alwaysdata fournit à l'application les variables `IP` et `PORT` sur lesquelles écouter : `server.js` les utilise en priorité. Les autres réglages (`MONGO_URI`, `STATS_TOKEN`, `STATS_BASE_PATH`) sont lus dans le même fichier `.env` que PHP : les secrets ne sont écrits qu'à un seul endroit, jamais dans l'interface d'administration. `STATS_BASE_PATH` permet au service de reconnaître ses routes, que l'hébergeur lui transmette le préfixe `/stats-api` ou non.

Le site Node.js peut être mis en veille après une période sans visite : la première demande qui suit le réveille, ce qui prend quelques secondes. Si la page « Statistiques » affiche alors « momentanément indisponibles », il suffit de la recharger.

Vérification en SSH :

```bash
curl https://<compte>.alwaysdata.net/stats-api/health
# {"mongodb":"ok"}
curl -s -o /dev/null -w '%{http_code}\n' https://<compte>.alwaysdata.net/stats-api/stats/menus
# 401 (jeton exigé)
```

En cas de réponse « Connection to upstream failed », le programme Node.js ne démarre pas. La cause est écrite dans `~/admin/logs/sites/<année>/sites-<date>.log`. Pour l'afficher directement, lancer le service à la main en SSH :

```bash
cd ~/vite-gourmand/stats-service
IP=127.0.0.1 PORT=8111 node --env-file=../.env server.js   # Ctrl+C pour arrêter
```

## 9. Site PHP

**Web > Sites** : modifier le site `<compte>.alwaysdata.net` (ou en ajouter un).

- Type : **PHP** ; répertoire racine : `vite-gourmand/public` (le champ est relatif au dossier personnel `/home/<compte>/`). Si le site d'un ancien projet existait, vérifier qu'il ne reste pas un ancien préfixe comme `www/` : Apache répondrait « Not Found ».
- Onglet SSL : cocher **Forcer HTTPS**. L'en-tête `Strict-Transport-Security` envoyé par `public/.htaccess` impose ensuite le HTTPS au navigateur.
- Le dossier `public/uploads/menus/` doit être accessible en écriture (c'est le cas par défaut : le site s'exécute avec l'utilisateur du compte). Le fichier `public/uploads/.htaccess` y interdit l'exécution de tout script.

## 10. Mots de passe de démonstration

Les mots de passe des comptes de démonstration sont publiés dans le README. En production, celui de l'administrateur est remplacé, en SSH :

```bash
php tools/set-password.php jose@vite-gourmand.test
```

Le mot de passe est saisi deux fois sans s'afficher et doit respecter la politique du site. Il n'apparaît ni dans l'historique du terminal ni dans le dépôt. Il est communiqué aux correcteurs uniquement dans la copie à rendre.

## 11. Vérifications après la mise en ligne

| N° | Vérification | Résultat attendu |
|---|---|---|
| P1 | Ouvrir `http://<compte>.alwaysdata.net` | Redirection vers `https://` ; bandeau « Site de démonstration » visible |
| P2 | Ouvrir `https://<compte>.alwaysdata.net/.env`, `/vendor/autoload.php` et `/uploads/menus/` | Erreur 403 ou 404, jamais un contenu |
| P3 | Carte des menus, filtres, fiche d'un menu | Menus et photos affichés |
| P4 | Créer un compte avec une vraie adresse e-mail | E-mail de bienvenue reçu (vérifier aussi les indésirables) |
| P5 | « Mot de passe oublié » sur ce compte | Lien reçu, nouveau mot de passe accepté |
| P6 | Commander un menu livré hors de Bordeaux | Frais de livraison calculés (service de l'IGN joint) ; e-mail de confirmation reçu |
| P7 | Se connecter en José avec l'**ancien** mot de passe | Refusé ; le nouveau mot de passe fonctionne |
| P8 | José : « Statistiques » | Graphique affiché (la base Atlas est remplie automatiquement à la première ouverture) |
| P9 | Atlas : collection `vite_gourmand_stats.orders` | Les commandes y figurent, sans donnée personnelle |
| P10 | Formulaire de contact | Message reçu dans la boîte `CONTACT_EMAIL` |
| P11 | phpMyAdmin d'alwaysdata : dernière ligne de `contact_messages` | `ip_address` = votre adresse IP publique (et non celle d'un serveur de l'hébergeur) |
| P12 | Outils de développement du navigateur, onglet Application | Cookie `vg_session` marqué `Secure` et `HttpOnly` |
| P13 | Provoquer une erreur (par exemple désactiver le site Node.js des statistiques puis ouvrir les statistiques) | Message clair, aucun détail technique affiché |
| P14 | Ouvrir `https://<compte>.alwaysdata.net/stats-api/stats/menus` dans le navigateur | Erreur 401 « Jeton manquant ou invalide », aucune statistique |

## 12. Mises à jour

Après chaque fusion dans `main` :

```bash
ssh <compte>@ssh-<compte>.alwaysdata.net
cd vite-gourmand
sh tools/deploy.sh
```

Le script récupère la branche `main`, installe les dépendances de production et vérifie la syntaxe PHP. Si `stats-service/` a changé, redémarrer le site Node.js (**Web > Sites**, bouton de redémarrage). Si une évolution modifie la structure de la base, le script SQL de migration est à appliquer à la main : `01_schema.sql` efface toutes les données.

## 13. Journaux, sauvegardes et retour arrière

- **Journaux** : dans `~/admin/logs/` ; la sortie du service de statistiques est dans `~/admin/logs/sites/<année>/sites-<date>.log`. Les erreurs de l'API sont préfixées `[API]`, celles des statistiques `[STATS]`, celles du formulaire de contact `[CONTACT]`.
- **Sauvegardes** : alwaysdata sauvegarde chaque jour les fichiers et les bases du compte. Avant une opération risquée, faire une sauvegarde manuelle :
  `mysqldump -h mysql-<compte>.alwaysdata.net -u <utilisateur> -p <compte>_vitegourmand > ~/sauvegarde-$(date +%F).sql`
- **Retour arrière** : `git checkout <tag précédent>`, puis `composer install --no-dev`. MongoDB n'est qu'une copie : le bouton « Resynchroniser les statistiques » la reconstruit à partir de MariaDB.
