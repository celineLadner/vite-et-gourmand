FROM node:22-alpine

WORKDIR /app

# Installation des dépendances (couche mise en cache tant que package*.json ne change pas)
COPY package*.json ./
RUN npm ci --omit=dev

COPY server.js stats.js ./

# Exécution avec l'utilisateur non privilégié fourni par l'image
USER node

EXPOSE 8010
CMD ["node", "server.js"]
