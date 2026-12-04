# Infrastructure Jobs

- A job is a queue delivery mechanism, like a controller: it receives the message and invokes a UseCase.
- Jobs rarely log. The UseCase logs the input context, and `Queue::before`, `Queue::after` and `Queue::failing` log start, completion and failure centrally.
- Queue names and timeouts live in `config/horizon.php`.
- Application reaches jobs only through dispatcher interfaces, so jobs can run inline in tests and queue mechanics stay in Infrastructure.
