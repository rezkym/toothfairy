# Image service WhatsApp staging [D-394]. Konteks build = root repo (lihat docker-compose.staging.yml dan .dockerignore).
FROM node:24-slim

ENV NODE_ENV=production
WORKDIR /app

# Skrip install tidak dijalankan, sama dengan development (.npmrc root `ignore-scripts=true`, 07-environments.md §Aturan instalasi paket).
COPY whatsapp-service/package.json whatsapp-service/package-lock.json ./
RUN npm ci --omit=dev --ignore-scripts

COPY whatsapp-service/src ./src

# Sesi Baileys hanya-pemilik (permission 700) [04-security-privacy.md §Secret]; volume bernama mewarisi izin ini.
RUN mkdir -p storage/auth && chown -R node:node storage && chmod 700 storage/auth
USER node

CMD ["node", "src/server.ts"]
