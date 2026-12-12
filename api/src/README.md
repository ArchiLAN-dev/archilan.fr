# Backend Source Boundaries

Symfony owns business rules, persistence, authentication, authorization, and external integrations.

Each bounded context uses four layers:

- `Domain`: entities, value objects, domain services, repository interfaces.
- `Application`: commands, queries, handlers, use cases, DTOs.
- `Infrastructure`: Doctrine repositories, external adapters, Messenger handlers.
- `Presentation`: controllers and request/response mapping.

Controllers translate HTTP to application commands or queries. They must not contain business rules.

There are 23 bounded contexts; the authoritative list is `DddArchitectureValidator::CONTEXTS`, checked by
`php bin/console app:architecture:ddd`. The layer rules and the sub-folder taxonomy are in `api/CLAUDE.md`.
