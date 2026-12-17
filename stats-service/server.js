"use strict";

// Service de statistiques (MongoDB).
// Seule l'API PHP l'appelle, avec un jeton partagé : en Docker il reste sur le réseau interne ;
// sur alwaysdata (offre gratuite, sans « service ») il est publié en HTTPS sous un préfixe, ex. /stats-api.
//
// GET  /health                 : état de la connexion à MongoDB (sans jeton)
// PUT  /orders/:id             : enregistre ou met à jour une commande
// PUT  /orders                 : remplace toutes les commandes (resynchronisation complète)
// GET  /stats/menus?from=&to=&menuId= : commandes et chiffre d'affaires par menu
const http = require("node:http");
const crypto = require("node:crypto");
const { MongoClient } = require("mongodb");
const { ValidationError, toOrderDocument, buildFilter, menuStatsPipeline, stripBasePath } = require("./stats");

// Adresse d'écoute : variables IP et PORT fournies par l'hébergeur (alwaysdata), sinon STATS_HOST et STATS_PORT.
// Sans adresse précisée, Node écoute sur toutes les interfaces (cas du conteneur Docker).
const PORT = Number(process.env.PORT || process.env.STATS_PORT || 8010);
const HOST = process.env.IP || process.env.STATS_HOST || undefined;
const MONGO_URI = process.env.MONGO_URI;
const STATS_TOKEN = process.env.STATS_TOKEN || "";
const DB_NAME = process.env.STATS_DB || "vite_gourmand_stats";
// Préfixe d'URL facultatif quand l'hébergeur publie le service sous un chemin (ex. /stats-api)
const BASE_PATH = process.env.STATS_BASE_PATH || "";
const MAX_BODY_BYTES = 5 * 1024 * 1024;

if (!MONGO_URI) {
  console.error("Variable MONGO_URI manquante.");
  process.exit(1);
}
if (STATS_TOKEN.length < 16) {
  console.error("Variable STATS_TOKEN manquante ou trop courte (16 caractères minimum).");
  process.exit(1);
}

function sendJson(response, status, payload) {
  response.writeHead(status, {
    "Content-Type": "application/json; charset=utf-8",
    "Cache-Control": "no-store",
    "X-Content-Type-Options": "nosniff",
  });
  response.end(JSON.stringify(payload));
}

/** Comparaison en temps constant : la durée de la réponse ne renseigne pas sur le jeton. */
function isAuthorized(request) {
  const header = request.headers.authorization || "";
  const expected = Buffer.from(`Bearer ${STATS_TOKEN}`);
  const received = Buffer.from(header);
  return received.length === expected.length && crypto.timingSafeEqual(received, expected);
}

function readJson(request) {
  return new Promise((resolve, reject) => {
    let size = 0;
    const chunks = [];
    request.on("data", (chunk) => {
      size += chunk.length;
      if (size > MAX_BODY_BYTES) {
        reject(new ValidationError("Requête trop volumineuse."));
        request.destroy();
        return;
      }
      chunks.push(chunk);
    });
    request.on("end", () => {
      try {
        resolve(JSON.parse(Buffer.concat(chunks).toString("utf8")));
      } catch {
        reject(new ValidationError("Corps JSON invalide."));
      }
    });
    request.on("error", reject);
  });
}

async function start() {
  const client = new MongoClient(MONGO_URI, { serverSelectionTimeoutMS: 5000, appName: "vite-gourmand-stats" });
  await client.connect();
  const orders = client.db(DB_NAME).collection("orders");
  await orders.createIndex({ orderedDay: 1, menuId: 1 });

  const routes = {
    async "PUT /orders/:id"(request, id) {
      const document = toOrderDocument(await readJson(request));
      if (document._id !== id) throw new ValidationError("Identifiant incohérent.");
      await orders.replaceOne({ _id: id }, document, { upsert: true });
      return { saved: id };
    },

    async "PUT /orders"(request) {
      const body = await readJson(request);
      if (!Array.isArray(body?.orders)) throw new ValidationError("Liste de commandes attendue.");
      const documents = body.orders.map(toOrderDocument);
      if (documents.length) {
        await orders.bulkWrite(documents.map((document) => ({
          replaceOne: { filter: { _id: document._id }, replacement: document, upsert: true },
        })), { ordered: false });
      }
      // Les commandes absentes de la base relationnelle n'existent plus
      await orders.deleteMany({ _id: { $nin: documents.map((document) => document._id) } });
      return { count: documents.length };
    },

    async "GET /stats/menus"(request, _id, url) {
      const filter = buildFilter(url.searchParams);
      const [menus, allMenus, documents] = await Promise.all([
        orders.aggregate(menuStatsPipeline(filter)).toArray(),
        orders.aggregate([
          { $sort: { orderedDay: 1, _id: 1 } },
          { $group: { _id: "$menuId", menuTitle: { $last: "$menuTitle" } } },
          { $sort: { menuTitle: 1 } },
          { $project: { _id: 0, menuId: "$_id", menuTitle: 1 } },
        ]).toArray(),
        orders.estimatedDocumentCount(),
      ]);
      return { menus, allMenus, documents };
    },
  };

  const server = http.createServer(async (request, response) => {
    const url = new URL(request.url, "http://localhost");
    const pathname = stripBasePath(url.pathname, BASE_PATH);

    if (request.method === "GET" && pathname === "/health") {
      try {
        await client.db("admin").command({ ping: 1 });
        sendJson(response, 200, { mongodb: "ok" });
      } catch {
        sendJson(response, 503, { mongodb: "ko" });
      }
      return;
    }

    if (!isAuthorized(request)) {
      sendJson(response, 401, { error: "Jeton manquant ou invalide." });
      return;
    }

    const match = pathname.match(/^\/orders\/(\d+)$/);
    const key = `${request.method} ${match ? "/orders/:id" : pathname}`;
    const route = routes[key];
    if (!route) {
      sendJson(response, 404, { error: "Route interne introuvable." });
      return;
    }

    try {
      sendJson(response, 200, await route(request, match ? Number(match[1]) : null, url));
    } catch (error) {
      if (error instanceof ValidationError) {
        sendJson(response, 422, { error: error.message });
        return;
      }
      console.error(`[${key}]`, error.message);
      sendJson(response, 500, { error: "Erreur interne du service de statistiques." });
    }
  });

  server.listen(PORT, HOST, () => {
    console.log(`Service de statistiques actif sur ${HOST ?? "toutes les interfaces"}, port ${PORT}.`);
  });

  const shutdown = async () => {
    server.close();
    await client.close();
    process.exit(0);
  };
  process.on("SIGINT", shutdown);
  process.on("SIGTERM", shutdown);
}

start().catch((error) => {
  console.error("Impossible de démarrer le service de statistiques :", error.message);
  process.exit(1);
});
