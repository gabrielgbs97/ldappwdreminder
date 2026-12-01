# Packaging tools (zip, unzip and msgfmt), so they do not have to be installed on the machine.
# tools/lib.sh (pkg_image) builds it the first time it is needed; network access is required only
# then. If this file changes, bump the PKG_IMAGE tag in tools/lib.sh.
FROM docker.io/library/alpine:3.22
RUN apk add --no-cache zip unzip gettext tar
