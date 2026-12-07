# Dev queue worker: the Sail image + LibreOffice, started on demand to screenshot imported Word forms.
FROM sail-8.5/app
RUN apt-get update \
    && apt-get install -y --no-install-recommends libreoffice-writer-nogui fonts-crosextra-carlito fonts-crosextra-caladea fonts-liberation2 fonts-dejavu-core \
    && rm -rf /var/lib/apt/lists/*
