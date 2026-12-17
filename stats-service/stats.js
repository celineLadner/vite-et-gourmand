"use strict";

// Règles du service de statistiques, sans dépendance à MongoDB (testées par test/stats.test.js).

const STATUSES = ["pending", "accepted", "preparing", "delivering", "delivered", "awaiting_equipment", "completed", "cancelled"];
const DAY = /^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/;

class ValidationError extends Error {}

const isCount = (value) => Number.isInteger(value) && value >= 0;
const isText = (value, max) => typeof value === "string" && value.length > 0 && value.length <= max;

/**
 * Valide une commande envoyée par l'API PHP et la convertit en document MongoDB.
 * Les montants sont en centimes (entiers) : les sommes restent exactes.
 */
function toOrderDocument(order) {
  if (order === null || typeof order !== "object" || Array.isArray(order)) {
    throw new ValidationError("Commande invalide.");
  }
  const checks = [
    [Number.isInteger(order.id) && order.id > 0, "id"],
    [isText(order.orderNumber, 20), "orderNumber"],
    [Number.isInteger(order.menuId) && order.menuId > 0, "menuId"],
    [isText(order.menuTitle, 150), "menuTitle"],
    [STATUSES.includes(order.status), "status"],
    [Number.isInteger(order.peopleCount) && order.peopleCount > 0, "peopleCount"],
    [isCount(order.menuRevenueCents), "menuRevenueCents"],
    [isCount(order.deliveryFeeCents), "deliveryFeeCents"],
    [isCount(order.totalCents), "totalCents"],
    [typeof order.orderedDay === "string" && DAY.test(order.orderedDay), "orderedDay"],
  ];
  const invalid = checks.filter(([ok]) => !ok).map(([, field]) => field);
  if (invalid.length) {
    throw new ValidationError(`Champs invalides : ${invalid.join(", ")}.`);
  }

  return {
    _id: order.id,
    orderNumber: order.orderNumber,
    menuId: order.menuId,
    menuTitle: order.menuTitle,
    status: order.status,
    cancelled: order.status === "cancelled",
    peopleCount: order.peopleCount,
    menuRevenueCents: order.menuRevenueCents,
    deliveryFeeCents: order.deliveryFeeCents,
    totalCents: order.totalCents,
    orderedDay: order.orderedDay,
  };
}

/**
 * Filtres de la requête : période (date de commande, bornes incluses) et menu.
 * Renvoie le filtre MongoDB correspondant.
 */
function buildFilter(searchParams) {
  const from = searchParams.get("from") || "";
  const to = searchParams.get("to") || "";
  const menu = searchParams.get("menuId") || "";
  const filter = {};

  if (from && !DAY.test(from)) throw new ValidationError("Date de début invalide.");
  if (to && !DAY.test(to)) throw new ValidationError("Date de fin invalide.");
  if (from && to && from > to) throw new ValidationError("La date de début doit précéder la date de fin.");
  // Les dates AAAA-MM-JJ se comparent comme des chaînes : l'ordre alphabétique est l'ordre chronologique
  if (from || to) {
    filter.orderedDay = {};
    if (from) filter.orderedDay.$gte = from;
    if (to) filter.orderedDay.$lte = to;
  }
  if (menu) {
    const menuId = Number(menu);
    if (!Number.isInteger(menuId) || menuId <= 0) throw new ValidationError("Menu invalide.");
    filter.menuId = menuId;
  }
  return filter;
}

/**
 * Agrégation par menu : nombre de commandes (hors annulées), commandes annulées,
 * chiffre d'affaires des menus (après remise), frais de livraison et total encaissé.
 * Le titre retenu est celui de la commande la plus récente (un menu peut avoir été renommé).
 */
function menuStatsPipeline(filter) {
  const notCancelled = (field) => ({ $cond: ["$cancelled", 0, field] });
  return [
    { $match: filter },
    { $sort: { orderedDay: 1, _id: 1 } },
    {
      $group: {
        _id: "$menuId",
        menuTitle: { $last: "$menuTitle" },
        orders: { $sum: notCancelled(1) },
        cancelled: { $sum: { $cond: ["$cancelled", 1, 0] } },
        people: { $sum: notCancelled("$peopleCount") },
        menuRevenueCents: { $sum: notCancelled("$menuRevenueCents") },
        deliveryFeeCents: { $sum: notCancelled("$deliveryFeeCents") },
        totalCents: { $sum: notCancelled("$totalCents") },
      },
    },
    { $sort: { orders: -1, menuRevenueCents: -1, menuTitle: 1 } },
    {
      $project: {
        _id: 0, menuId: "$_id", menuTitle: 1, orders: 1, cancelled: 1, people: 1,
        menuRevenueCents: 1, deliveryFeeCents: 1, totalCents: 1,
      },
    },
  ];
}

/**
 * Retire le préfixe sous lequel l'hébergeur publie le service (ex. « /stats-api »).
 * Le chemin est rendu tel quel s'il ne commence pas par ce préfixe :
 * le service fonctionne que le proxy transmette le préfixe ou non.
 */
function stripBasePath(pathname, basePath) {
  const prefix = (basePath || "").replace(/\/+$/, "");
  if (!prefix || (pathname !== prefix && !pathname.startsWith(`${prefix}/`))) return pathname;
  return pathname.slice(prefix.length) || "/";
}

module.exports = { STATUSES, ValidationError, toOrderDocument, buildFilter, menuStatsPipeline, stripBasePath };
