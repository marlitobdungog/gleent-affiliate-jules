FROM node:22-alpine AS build

ARG VITE_API_BASE_URL=
ARG BACKEND_URL=http://localhost:8000

WORKDIR /app

ENV VITE_API_BASE_URL=$VITE_API_BASE_URL

COPY package*.json ./
RUN --mount=type=secret,id=qa_proxy_ca \
    if [ -f /run/secrets/qa_proxy_ca ]; then \
        export NODE_EXTRA_CA_CERTS=/run/secrets/qa_proxy_ca; \
    fi \
    && npm ci

COPY . .
RUN npm run build

FROM nginx:1.27-alpine

ARG BACKEND_URL=http://localhost:8000

COPY docker/frontend/default.conf /etc/nginx/conf.d/default.conf
RUN sed -i "s|__BACKEND_URL__|${BACKEND_URL}|g" /etc/nginx/conf.d/default.conf
COPY docker/frontend/05-cloud-run-dns-resolver.sh /docker-entrypoint.d/05-cloud-run-dns-resolver.sh
RUN chmod +x /docker-entrypoint.d/05-cloud-run-dns-resolver.sh
COPY --from=build /app/dist /usr/share/nginx/html

EXPOSE 80
