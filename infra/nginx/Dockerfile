FROM node:22-alpine AS build
WORKDIR /app
COPY front/package.json front/package-lock.json ./
RUN npm ci
COPY front/ ./
ARG VITE_BASE=/sistema-mora-imsj/
RUN npm run build

FROM nginxinc/nginx-unprivileged:alpine
# Parches de seguridad de Alpine publicados después de la imagen base.
USER root
RUN apk upgrade --no-cache
USER nginx
COPY infra/nginx/prod.conf /etc/nginx/conf.d/default.conf
COPY infra/nginx/seguridad.conf /etc/nginx/snippets/seguridad.conf
COPY --from=build /app/dist /usr/share/nginx/html/sistema-mora-imsj
EXPOSE 8080 8443

