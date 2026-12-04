# ShopWired Infrastructure Layer

- Return API data through `ShopwiredResponseParserTrait`.
- Response DTOs extend `Spatie\LaravelData\Data`, implement `DomainConvertible` and have `toDomain()`.
- Embeds return different shapes per embed type; check the API docs and verify the real response before writing the DTO.
- Update semantics differ per endpoint (PATCH versus full replace, where a missing field is deleted); test each update endpoint manually before implementing it.
