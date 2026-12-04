# The verify stack's Linnworks vendor fake (ADR-0020); compose.yaml builds it from the head run's stack files.
# intentional: FROM the run's runtime image for its pdo_pgsql; the app and worker images stay unchanged.
ARG RUNTIME_IMAGE
FROM ${RUNTIME_IMAGE}
COPY --chmod=0444 fake.php /srv/fake.php
ENV PHP_CLI_SERVER_WORKERS=4
ENTRYPOINT []
CMD ["php", "-S", "0.0.0.0:8080", "/srv/fake.php"]
