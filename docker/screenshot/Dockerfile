# Placeholder. The real Playwright screenshot service is built in Task 9.
FROM node:22-alpine
WORKDIR /app
RUN printf "require('http').createServer((q,r)=>{r.end('screenshot placeholder')}).listen(3000)\n" > server.js
EXPOSE 3000
HEALTHCHECK --interval=10s --timeout=3s CMD wget -qO- http://127.0.0.1:3000/ || exit 1
CMD ["node", "server.js"]
