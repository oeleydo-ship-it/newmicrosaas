# Internal screenshot service. Official Playwright image (Chromium + deps), pinned by tag; must match the "playwright"
# version in package.json. Runs as the unprivileged `pwuser` with the Chromium sandbox ON.
FROM mcr.microsoft.com/playwright:v1.57.0-noble AS base

ENV NODE_ENV=production \
    PLAYWRIGHT_SKIP_BROWSER_DOWNLOAD=1 \
    HOME=/home/pwuser

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --omit=dev --ignore-scripts --no-audit --no-fund && npm cache clean --force
COPY src ./src

USER pwuser
EXPOSE 3000
HEALTHCHECK --interval=10s --timeout=3s --start-period=5s --retries=5 \
  CMD node -e "fetch('http://127.0.0.1:3000/health').then(r=>process.exit(r.ok?0:1)).catch(()=>process.exit(1))"
CMD ["node", "src/server.js"]

# Test image (not used by compose): docker build --target test -t screenshot-service-test screenshot-service
FROM base AS test
USER root
COPY test ./test
COPY seccomp.json ./seccomp.json
USER pwuser
CMD ["npm", "test"]

# Last stage = the default build target: production, WITHOUT tests.
FROM base AS production
