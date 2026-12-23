# ADR 0001: examples of decisions worth an ADR

- Status: accepted
- Date: 2026-12-22
- Decider: Gate (engineer)

## Context

New repos cloned from this template need to know which choices are worth
recording and which are noise.

## Decision

Write an ADR when choosing a framework or major dependency, a deploy target
(Workers vs Pages vs Docker on inducive-1), a data schema shape or migration
strategy, an auth/payments integration, or any trade-off a reader would
question later ("why not X?"). Do not write ADRs for formatting, naming or
anything the code and README already answer.

## Consequences

The ADR folder stays small and trustworthy; superseding a decision means adding
a new record, never editing an accepted one.

## Sources

adr.github.io; docs/adr/0000-template.md (2026-12-22).
