"use strict";

// Service interne de statistiques (MongoDB).
// Il n'est pas exposé au navigateur : seule l'API PHP l'appelle, avec un jeton partagé.
const http = require("node:http");
const { MongoClient } = require("mongodb");

const PORT = Number(process.env.STATS_PORT || 8010);
const MONGO_URI = process.env.MONGO_URI;

if (!MONGO_URI) {
  console.error("Variable MONGO_URI manquante.");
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

async function start() {
  const client = new MongoClient(MONGO_URI, {
    serverSelectionTimeoutMS: 5000,
    appName: "vite-gourmand-stats",
  });
  await client.connect();

  const server = http.createServer(async (request, response) => {
    const url = new URL(request.url, "http://localhost");

    if (request.method === "GET" && url.pathname === "/health") {
      try {
        await client.db("admin").command({ ping: 1 });
        sendJson(response, 200, { mongodb: "ok" });
      } catch {
        sendJson(response, 503, { mongodb: "ko" });
      }
      return;
    }

    sendJson(response, 404, { error: "Route interne introuvable." });
  });

  server.listen(PORT, () => {
    console.log(`Service de statistiques actif sur le port ${PORT}.`);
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
