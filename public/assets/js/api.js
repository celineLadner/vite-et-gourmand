/**
 * Client de l'API PHP : requêtes JSON vers /api/*.php.
 */

export class ApiError extends Error {
  constructor(message, status, details = {}) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.details = details;
  }
}

async function request(method, endpoint, body, { signal } = {}) {
  const options = {
    method,
    signal,
    credentials: "same-origin",
    headers: { Accept: "application/json" },
  };

  if (body !== undefined) {
    options.headers["Content-Type"] = "application/json";
    options.body = JSON.stringify(body);
  }

  let response;
  try {
    response = await fetch(`/api/${endpoint}`, options);
  } catch (error) {
    if (error.name === "AbortError") throw error;
    throw new ApiError("Le serveur est injoignable. Vérifiez votre connexion.", 0);
  }

  const data = await response.json().catch(() => ({}));
  if (!response.ok) {
    throw new ApiError(data.error || "Une erreur est survenue.", response.status, data);
  }
  return data;
}

export const api = {
  get: (endpoint, options) => request("GET", endpoint, undefined, options),
  post: (endpoint, body) => request("POST", endpoint, body),
  put: (endpoint, body) => request("PUT", endpoint, body),
  delete: (endpoint, body) => request("DELETE", endpoint, body),
};
