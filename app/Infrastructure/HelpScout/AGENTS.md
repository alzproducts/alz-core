# HelpScout Infrastructure

- Calls use direct HTTP parsed into Spatie DTOs, with the SDK's OAuth2 authenticator for tokens only, because the SDK drops fields (notably `snooze`) when it hydrates entities.
