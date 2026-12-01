# Helpers shared by tools/*.sh and tests/e2e/*.sh (sourced with ". tools/lib.sh").
#
# Container engine: the "docker" command by default. There is NO automatic detection.
# To use Podman (because there is no docker wrapper, or because it is not in the PATH):
#
#   CONTAINER_ENGINE=podman tools/build.sh
#   CONTAINER_ENGINE=/opt/podman/bin/podman tools/build.sh
#
# It must be a single command or a path (it is always quoted, so the path may contain spaces).
CONTAINER_ENGINE="${CONTAINER_ENGINE:-docker}"

# ctr <args...>: runs the container engine with those arguments.
ctr() {
    "$CONTAINER_ENGINE" "$@"
}

# Packaging tools (zip, unzip, msgfmt) run inside a container, so they do not have to be installed on
# the machine. The image is built once from tools/package.Dockerfile.
PKG_IMAGE="localhost/ldappwdreminder-pkg:1"

# pkg_image: builds the packaging image if it does not exist yet (needs ROOT to be defined).
pkg_image() {
    ctr image inspect "$PKG_IMAGE" >/dev/null 2>&1 && return 0
    echo "== Building the packaging image $PKG_IMAGE (first time only)" >&2
    ctr build -q -t "$PKG_IMAGE" -f "$ROOT/tools/package.Dockerfile" "$ROOT/tools" >/dev/null
}
