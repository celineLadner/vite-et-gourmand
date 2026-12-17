"use strict";

const { test } = require("node:test");
const assert = require("node:assert/strict");
const { ValidationError, toOrderDocument, buildFilter, menuStatsPipeline, stripBasePath } = require("../stats");

const order = {
  id: 12, orderNumber: "VG-2026-0012", menuId: 3, menuTitle: "L'Escapade végétale", status: "completed",
  peopleCount: 8, menuRevenueCents: 23200, deliveryFeeCents: 0, totalCents: 23200, orderedDay: "2026-12-01",
};

test("une commande valide devient un document identifié par son numéro interne", () => {
  const document = toOrderDocument(order);
  assert.equal(document._id, 12);
  assert.equal(document.cancelled, false);
  assert.equal(document.totalCents, 23200);
});

test("une commande annulée est marquée comme telle", () => {
  assert.equal(toOrderDocument({ ...order, status: "cancelled" }).cancelled, true);
});

test("les champs invalides sont tous signalés", () => {
  assert.throws(
    () => toOrderDocument({ ...order, totalCents: 12.5, status: "shipped", orderedDay: "2026-13-01" }),
    (error) => error instanceof ValidationError && /status, totalCents, orderedDay/.test(error.message),
  );
  assert.throws(() => toOrderDocument([order]), ValidationError);
});

test("le filtre de période inclut ses deux bornes", () => {
  const filter = buildFilter(new URLSearchParams("from=2026-01-01&to=2026-06-30&menuId=4"));
  assert.deepEqual(filter, { orderedDay: { $gte: "2026-01-01", $lte: "2026-06-30" }, menuId: 4 });
  assert.deepEqual(buildFilter(new URLSearchParams("")), {});
});

test("un filtre incohérent ou mal formé est refusé", () => {
  assert.throws(() => buildFilter(new URLSearchParams("from=2026-06-30&to=2026-01-01")), /précéder/);
  assert.throws(() => buildFilter(new URLSearchParams("from=01/01/2026")), ValidationError);
  assert.throws(() => buildFilter(new URLSearchParams("menuId=abc")), ValidationError);
  assert.throws(() => buildFilter(new URLSearchParams({ from: '{"$gt":""}' })), ValidationError);
});

test("l'agrégation applique le filtre puis regroupe par menu", () => {
  const pipeline = menuStatsPipeline({ menuId: 2 });
  assert.deepEqual(pipeline[0], { $match: { menuId: 2 } });
  assert.equal(pipeline.find((stage) => stage.$group).$group._id, "$menuId");
});

test("le préfixe de publication est retiré du chemin, qu'il soit transmis ou non", () => {
  assert.equal(stripBasePath("/stats-api/orders/12", "/stats-api"), "/orders/12");
  assert.equal(stripBasePath("/stats-api", "/stats-api/"), "/");
  assert.equal(stripBasePath("/orders/12", "/stats-api"), "/orders/12");
  assert.equal(stripBasePath("/stats-apix/health", "/stats-api"), "/stats-apix/health");
  assert.equal(stripBasePath("/health", ""), "/health");
});
