FROM debian:bookworm-slim
RUN apt-get update && apt-get install -y --no-install-recommends \
    strongswan-starter strongswan-charon libcharon-extra-plugins \
    libcharon-extauth-plugins libstrongswan-standard-plugins \
    curl ca-certificates iproute2 && rm -rf /var/lib/apt/lists/*
COPY ipsec.conf /etc/ipsec.conf
RUN ln -sf /run/ipsec.secrets /etc/ipsec.secrets
COPY probar.sh /usr/local/bin/probar
RUN sed -i 's/\r$//' /etc/ipsec.conf /usr/local/bin/probar && chmod 755 /usr/local/bin/probar
ENTRYPOINT ["/usr/local/bin/probar"]
