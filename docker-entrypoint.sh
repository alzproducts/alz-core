#!/bin/bash
set -e

RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

log_info() {
    echo -e "${BLUE}[INFO]${NC} $1"
}

log_success() {
    echo -e "${GREEN}[SUCCESS]${NC} $1"
}

log_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

log_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

log_info "Starting Laravel Octane entrypoint script..."

if [ -z "$APP_ENV" ]; then
    log_warning "APP_ENV not set, defaulting to 'production'"
    export APP_ENV=production
fi

log_info "Environment: $APP_ENV"
log_info "Laravel version: $(php artisan --version)"

log_info "Validating environment variables..."

REQUIRED_VARS=("APP_KEY" "DB_CONNECTION")

for VAR in "${REQUIRED_VARS[@]}"; do
    if [ -z "${!VAR}" ]; then
        log_error "Required environment variable $VAR is not set!"
        exit 1
    fi
done

log_success "Environment variables validated"

if [ -n "$PORT" ]; then
    log_info "Railway PORT detected: $PORT"
    export OCTANE_PORT=$PORT
else
    log_info "No PORT variable, using default: 8000"
    export PORT=8000
    export OCTANE_PORT=8000
fi

if [ "${SKIP_DB_CHECK}" != "true" ]; then
    log_info "Checking database connectivity..."

    MAX_RETRIES=${DB_CONNECT_RETRIES:-90}
    RETRY_COUNT=0

    while [ $RETRY_COUNT -lt $MAX_RETRIES ]; do
        # intentional: db:ping, not artisan's database report commands, which need the intl extension absent from the runtime image
        if DB_CHECK_OUTPUT=$(php artisan db:ping 2>&1); then
            log_success "Database connection established"
            break
        else
            RETRY_COUNT=$((RETRY_COUNT + 1))
            if [ $RETRY_COUNT -eq $MAX_RETRIES ]; then
                log_error "Failed to connect to database after $MAX_RETRIES attempts"
                log_error "Last error: ${DB_CHECK_OUTPUT}"
                exit 1
            fi
            log_warning "Database not ready, retrying ($RETRY_COUNT/$MAX_RETRIES)..."
            sleep 2
        fi
    done
else
    log_warning "Database connectivity check skipped (SKIP_DB_CHECK=true)"
fi

if [ "${AUTO_MIGRATE}" = "true" ]; then
    log_info "Running database migrations..."

    if php artisan migrate --force --no-interaction; then
        log_success "Database migrations completed"
    else
        log_error "Database migrations failed!"
        exit 1
    fi
else
    log_info "Auto-migration disabled (set AUTO_MIGRATE=true to enable)"
fi

log_info "Running Laravel optimization commands..."

php artisan config:clear
php artisan route:clear
php artisan view:clear

if php artisan config:cache; then
    log_success "Configuration cached"
else
    log_error "Failed to cache configuration"
    exit 1
fi

if php artisan route:cache; then
    log_success "Routes cached"
else
    log_error "Failed to cache routes"
    exit 1
fi

if php artisan event:cache; then
    log_success "Events cached"
else
    log_error "Event caching failed"
    exit 1
fi

log_success "Laravel optimization completed"

if [ "${DISPATCH_BASELINE_SYNCS}" = "true" ]; then
    log_info "Dispatching baseline sync jobs..."
    if php artisan app:dispatch-baseline-syncs; then
        log_success "Baseline sync jobs dispatched"
    else
        log_warning "Failed to dispatch baseline sync jobs (non-fatal)"
    fi
else
    log_info "Baseline sync dispatch disabled (set DISPATCH_BASELINE_SYNCS=true to enable)"
fi

log_info "Octane Configuration:"
log_info "  - Server: Swoole"
log_info "  - Host: 0.0.0.0"
log_info "  - Port: ${OCTANE_PORT}"
log_info "  - Workers: ${OCTANE_WORKERS:-auto}"
log_info "  - Task Workers: ${OCTANE_TASK_WORKERS:-auto}"
log_info "  - Max Requests: ${OCTANE_MAX_REQUESTS:-500}"

log_success "Entrypoint script completed successfully"
log_info "Starting Octane server..."

exec "$@"
