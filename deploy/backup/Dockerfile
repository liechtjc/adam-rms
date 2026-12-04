# Nightly encrypted database backup for the production stack
# 1.3.0 or later is needed for post-quantum keys (age1pq1...)
FROM golang:1.26-alpine AS age
RUN CGO_ENABLED=0 go install filippo.io/age/cmd/age@v1.4.0

FROM rclone/rclone:1.68 AS rclone

# Same MySQL family as the database, so mysqldump matches the server
FROM mysql:8.0
RUN microdnf install -y python3 gzip tzdata && microdnf clean all
COPY --from=age /go/bin/age /usr/local/bin/age
COPY --from=rclone /usr/local/bin/rclone /usr/local/bin/rclone
COPY backup.sh mail.py /usr/local/bin/
RUN chmod 755 /usr/local/bin/backup.sh /usr/local/bin/mail.py
ENTRYPOINT ["/usr/local/bin/backup.sh"]
CMD ["daemon"]
