# HelpScout Infrastructure

- Calls use direct HTTP parsed into Spatie DTOs, with the SDK's OAuth2 authenticator for tokens only, because the SDK drops fields (notably `snooze`) when it hydrates entities.
- Every `Responses/` DTO has a `toDomain()` returning the Domain value object.
- New endpoint: add the Domain value object in `Domain/CustomerService/ValueObjects/`, the DTO with `toDomain()`, the interface method in `Application/Contracts/HelpScout/`, a client method using the parser's `parseEmbeddedCollectionToDomain()`, and the provider binding.
