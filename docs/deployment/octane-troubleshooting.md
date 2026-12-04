# Laravel Octane Troubleshooting Guide

Common issues and solutions when working with Laravel Octane and Swoole.

---

## Installation Issues

### Issue: "Extension swoole is not installed"

**Symptoms**:
```
Laravel\Octane\Exceptions\DependencyMissingException
Extension swoole is not installed
```

**Solutions**:

**Local development (native PHP)**:
1. Verify `ext-swoole` is in `composer.json`:
   ```json
   "require": {
       "ext-swoole": "*"
   }
   ```
2. Verify the host PHP loads Swoole (the [local setup prerequisites](../guides/local-setup.md#prerequisites)):
   ```bash
   php -m | grep swoole
   ```
3. The dev stack (`bin/stack up`) and the verify skill build their own images with Swoole, so neither needs it on the host. Rebuild the stack's images with `bin/stack down --images`, then `bin/stack up`.

**Production (Railway)**:
- The `Dockerfile` compiles Swoole from PECL ([Docker Production Deployment](docker-production-deployment.md))
- If missing, check the build log and ensure `ext-swoole` is in the `require` section (not `require-dev`)

---

## Development Workflow Issues

### Issue: Code changes not reflected

**Symptoms**:
- Updated code but seeing old behavior
- New routes not found
- Configuration changes ignored

**Solutions**:

**Option 1: Use the dev stack** (recommended for development)
```bash
bin/stack up
```
The stack's app mounts the checkout and runs `octane:start --watch`, so workers reload when files change. `bin/stack logs` follows its log.

**Option 2: Restart the stack**
```bash
bin/stack down
bin/stack up
```
`bin/stack down` removes the stack's volumes, so an unpaired worktree's database comes back empty and reseeded: any rows added to reproduce an issue are lost.

**Option 3: Verify a commit**: the verify skill (`.agents/skills/verify/SKILL.md`) builds its run from `git archive HEAD`, so commit first and run `verify down --evidence <dir>`, then `verify up --evidence <new dir>` (a fresh evidence dir), to pick up a change.

**What NOT to do**:
- ❌ Don't rebuild the stack's images (`bin/stack down --images`) for code changes
- ❌ Don't clear cache (Octane already handles this)

---

## State Management Issues

### Issue: Stale user data across requests

**Symptoms**:
- User A sees User B's data
- Authentication state persists incorrectly
- Session data bleeds between requests

**Root Cause**: Constructor injection of `Request` or `Application` container.

**Bad Pattern**:
```php
class OrderService {
    public function __construct(
        private Request $request,  // ❌ Stale across requests
        private Application $app   // ❌ Stale across requests
    ) {}
}
```

**Good Pattern**:
```php
class OrderService {
    public function process() {
        $request = request();  // ✅ Fresh per request
        $app = app();          // ✅ Fresh per request
    }
}
```

**Fix**:
1. Search for problematic patterns:
   ```bash
   grep -r "public function __construct.*Request" app/
   grep -r "public function __construct.*Application" app/
   ```
2. Replace constructor injection with runtime resolution
3. Test with multiple concurrent requests

---

### Issue: Database transaction leaks

**Symptoms**:
- Transactions from previous requests still open
- "Already in transaction" errors
- Data corruption across requests

**Root Cause**: Uncommitted transactions persist across Octane worker reuse.

**Bad Pattern**:
```php
DB::beginTransaction();
// ... queries
DB::commit();  // If exception occurs, transaction never committed
```

**Good Pattern**:
```php
// Preferred: Automatic rollback on exception
DB::transaction(function () {
    // ... queries
});

// If manual control needed:
try {
    DB::beginTransaction();
    // ... queries
    DB::commit();
} catch (\Exception $e) {
    DB::rollback();
    throw $e;
}
```

**Fix**:
1. Search for manual transactions:
   ```bash
   grep -r "DB::beginTransaction()" app/
   ```
2. Refactor to use closure pattern or proper try/catch/finally
3. Add tests for transaction rollback on exceptions

---

## Memory Issues

### Issue: Memory usage grows over time

**Symptoms**:
- Workers consuming increasing memory
- OOM (Out of Memory) errors
- Slow responses over time

**Solutions**:

**1. Lower max_request** (force worker restart):
```env
# .env
OCTANE_MAX_REQUESTS=250  # Down from 500
```

**2. Reduce worker count** (if on limited resources):
```env
OCTANE_WORKERS=2          # Down from 4
OCTANE_TASK_WORKERS=2     # Down from 6
```

**3. Monitor worker memory** in a verify run (`.agents/skills/verify/SKILL.md`), which runs the production image. The run loads the main checkout's `.env`, not the worktree's, so pass the settings under test as overrides:
```bash
.agents/skills/verify/verify up --evidence <dir> --env-override OCTANE_WORKERS=2 --env-override OCTANE_TASK_WORKERS=2
.agents/skills/verify/verify exec --evidence <dir> -- ps aux
```

**4. Check for memory leaks**:
- Large objects stored in static properties
- Uncleared event listeners
- Circular references preventing garbage collection

**5. Enable garbage collection** (config/octane.php):
```php
'listeners' => [
    OperationTerminated::class => [
        FlushOnce::class,
        FlushTemporaryContainerInstances::class,
        DisconnectFromDatabases::class,  // Uncomment this
        CollectGarbage::class,            // Uncomment this
    ],
],
```

---

## Performance Issues

### Issue: Slower than expected

**Symptoms**:
- Octane not faster than php-fpm
- Response times similar to traditional deployment

**Diagnosis**:

**1. Check worker count** in a verify run:
```bash
.agents/skills/verify/verify exec --evidence <dir> -- ps aux
```
Should show the configured number of Swoole workers.

**2. Verify worker reuse**:
Check logs for frequent worker restarts (indicates max_request too low).

**3. Profile with Telescope**, when it is enabled:
```bash
bin/stack up
# Visit: http://127.0.0.1:<port>/telescope (bin/stack port prints the port)
```
Look for:
- Database query counts (N+1 queries)
- Slow queries
- External API calls blocking requests

**4. Check for blocking operations**:
```php
// ❌ Bad: Blocks worker
$response = Http::get('https://slow-api.com/data');

// ✅ Good: Use queued jobs for slow operations
dispatch(new ProcessSlowApi());
```

---

## Testing Issues

### Issue: Tests fail with Octane enabled

**Symptoms**:
- Tests pass without Octane
- Tests fail when Octane server is running

**Solutions**:

**1. Run tests outside the Octane server**: `make test` runs Pest on the host, never through Octane. To run a test file against a migrated, seeded stack, use the verify skill's `test` verb:
```bash
make test
.agents/skills/verify/verify test --evidence <dir> tests/Feature/<path>Test.php
```

**2. Use RefreshDatabase trait**:
```php
use Illuminate\Foundation\Testing\RefreshDatabase;

class OrderTest extends TestCase {
    use RefreshDatabase;  // Ensures clean database per test
}
```

**3. Clear state between tests**:
```php
protected function tearDown(): void {
    // Clear static caches, singletons, etc.
    parent::tearDown();
}
```

---

## Production Issues

### Issue: Workers crashing on Railway

**Symptoms**:
- Frequent worker restarts in logs
- Health check failures
- 502 Bad Gateway errors

**Diagnosis**:

**1. Check Railway logs**:
```
# Look for:
- "Worker process has been stopped"
- "Segmentation fault"
- Memory errors
```

**2. Reduce resource usage**:
```env
# Railway environment variables
OCTANE_WORKERS=2          # Reduce from 4
OCTANE_TASK_WORKERS=2     # Reduce from 6
```

**3. Increase max_request**:
```env
OCTANE_MAX_REQUESTS=1000  # Up from 500
```
Prevents excessive worker restarts.

**4. Check for fatal errors**:
- Review application error logs
- Look for uncaught exceptions
- Check for infinite loops

---

### Issue: Health check failing

**Symptoms**:
- Railway deployment fails with "Health check timeout"
- `/up` endpoint returns 404 or times out

**Solutions**:

**1. Verify health check route exists** (routes/web.php):
```php
Route::get('/up', function () {
    return response()->json(['status' => 'ok'], 200);
});
```

**2. Test locally** on the production image, through the verify skill: its `up` waits for `/up` to answer healthy.
```bash
.agents/skills/verify/verify up --evidence <dir>
.agents/skills/verify/verify http --evidence <dir> GET /up
```

**3. Check Octane binding**:
Railway start command must use:
```bash
php artisan octane:start --server=swoole --host=0.0.0.0 --port=${PORT:-8000}
```

**4. Verify Railway health check path**:
- Railway Dashboard → Web Service → Settings → Deploy
- **Health Check Path**: `/up` (not `/health`)

---

## Common Questions

### Q: Should I use Octane for development?

**A**: Yes: `bin/stack up` runs Octane with `--watch`, plus a Horizon worker, Redis and the checkout's database, so development matches production's runtime.
```bash
bin/stack up
```

---

### Q: How do I debug issues in Octane?

**A**:
1. **Use Telescope**, when it is enabled: `http://127.0.0.1:<port>/telescope` (`bin/stack port`)
2. **Review logs**: `bin/stack logs` (the app) or `bin/stack logs worker`
3. **Add debug output**: Use `logger()->info()` (appears in logs)

---

### Q: Can I use XDebug with Octane?

**A**: Not in the dev stack: its image has no XDebug. Reproduce the issue in a Pest test and step through that on the host with XDebug instead.

---

### Q: How do I monitor worker health in production?

**A**:
```bash
# SSH into the Railway container (railway run runs locally, not on Railway)
railway ssh

# Check worker status
php artisan octane:status

# View worker metrics
ps aux | grep swoole
```

---

## Quick Reference

### Useful Commands

```bash
# Start the dev stack (Octane with auto-reload, Horizon, Redis, database)
bin/stack up

# Follow the app's log
bin/stack logs

# Stop the dev stack (keeps the built images)
bin/stack down

# Start Octane (production)
php artisan octane:start --server=swoole --host=0.0.0.0 --port=8000
```

### Configuration Files

- **Octane config**: `config/octane.php`
- **Environment variables**: `.env` (OCTANE_*)

### Getting Help

1. Check Laravel Octane docs: https://laravel.com/docs/13.x/octane
2. Review this troubleshooting guide
3. Search issue tracker: https://github.com/laravel/octane/issues
4. Check Swoole docs: https://www.swoole.co.uk/
