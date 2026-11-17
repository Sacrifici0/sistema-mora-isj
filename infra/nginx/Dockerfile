FROM node:22-alpine AS build
WORKDIR /app
COPY front/package.json front/package-lock.json ./
RUN npm ci
COPY front/ ./
ARG VITE_BASE=/sistema-mora-imsj/
RUN npm run build

FROM nginx:alpine
COPY infra/nginx/prod.conf /etc/nginx/conf.d/default.conf
COPY --from=build /app/dist /usr/share/nginx/html/sistema-mora-imsj
EXPOSE 80

