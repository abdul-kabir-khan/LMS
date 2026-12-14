# Windows demonstration only. Reuse the locally built Alpine runtime.
FROM ims/app:dev
USER root
RUN apk add --no-cache postgresql18 postgresql18-client && mkdir -p /var/lib/lms2 && chown app:app /var/lib/lms2
USER app
ENV PGDATA=/var/lib/lms2/data
COPY --chmod=755 database.sh /usr/local/bin/lms2-database
ENTRYPOINT ["/bin/sh", "/usr/local/bin/lms2-database"]
