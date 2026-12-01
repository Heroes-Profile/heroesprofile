#!/bin/sh
set -e

# The config is cached here, not in the build: Cloud Run's env vars and secrets only exist once the container
# runs. If this fails the container doesn't start, and Cloud Run keeps serving the previous revision.
php artisan config:cache

exec apache2-foreground
