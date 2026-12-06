# ShopWired Infrastructure Layer

- Embeds return different shapes per embed type; check the API docs and verify the real response before writing the DTO.
- Update semantics differ per endpoint (PATCH versus full replace, where a missing field is deleted); test each update endpoint manually before implementing it.
