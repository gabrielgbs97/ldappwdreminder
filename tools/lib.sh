# Utilidades compartidas por tools/*.sh y tests/e2e/*.sh (se incluye con ". tools/lib.sh").
#
# Motor de contenedores: por defecto el comando "docker". NO hay detección automática.
# Para usar Podman (porque no hay wrapper de docker, o porque no está en el PATH):
#
#   CONTAINER_ENGINE=podman tools/build.sh
#   CONTAINER_ENGINE=/opt/podman/bin/podman tools/build.sh
#
# Debe ser un único comando o una ruta (se cita siempre, así que admite espacios en la ruta).
CONTAINER_ENGINE="${CONTAINER_ENGINE:-docker}"

# ctr <args...>: ejecuta el motor de contenedores con esos argumentos.
ctr() {
    "$CONTAINER_ENGINE" "$@"
}
