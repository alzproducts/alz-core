# Infrastructure Layer

- Catch SDK and HTTP exceptions in the `*HttpTransport` class and translate them to Domain exceptions; clients never inline try-catch.
- Log before translating: the SDK detail does not survive into the Domain exception.
- Never let an SDK exception escape to Application.
- Keep domain exception messages static; pass IDs, field names and reasons as constructor parameters.
- A client does structural mapping only, through a `final readonly` Request class with a static factory. Application interfaces take pre-resolved commands with opaque external IDs; resolving SKU to ID or supplier to ID is orchestration and belongs in the UseCase.
