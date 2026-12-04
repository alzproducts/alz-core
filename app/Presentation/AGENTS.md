# Presentation Layer

- Catch exceptions only at the delivery boundary (HTTP, console), never to log or suppress.
- A console command catches domain exceptions, prints `$this->error(...)` and returns `self::FAILURE`.
- No business logic in Presentation; delegate to Application use cases.
- HTTP input uses Spatie LaravelData DTOs, never a Laravel `FormRequest`.
- Presentation speaks Laravel to the framework and business concepts to users; use that to settle a case no rule covers.
