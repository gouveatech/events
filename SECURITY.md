# Security Policy

## Supported versions

The `main` branch is the current development line. No stable release has been published yet.

## Reporting a vulnerability

Please use GitHub's private vulnerability reporting for `gouveatech/events`. Do not put exploit details, credentials, customer data, or tenant identifiers in a public issue. If private reporting is unavailable, contact the repository owner through the security contact listed on the GitHub organization profile.

## Security boundaries

The dispatcher invokes explicitly registered callables with an event object. It does not establish trust in the emitter or event contents. Consumers must validate external data, authorize domain actions, and keep scoped dependencies out of long-lived callables. Listener exceptions intentionally propagate to the caller.
