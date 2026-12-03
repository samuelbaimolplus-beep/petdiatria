#!/usr/bin/env bash
set -euo pipefail

# Nginx debe poder leer los recursos públicos antes de activar la nueva versión.
# Los archivos creados al empaquetar un ZIP pueden llegar con permisos 0600.
project_dir="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../../.." && pwd)"
find "$project_dir/public" -type d -exec chmod 0755 {} +
find "$project_dir/public" -type f -exec chmod 0644 {} +
