# Phase 26 R2 — Physical database diagram and catalog

Target: 55 public base tables and 30 recorded migrations. The [table inventory](TABLE-INVENTORY.md) names each expected table and its business purpose. The [logical ERD](LOGICAL-ERD.md) is the presentation-friendly diagram. Older diagrams are historical documentation, not the R2 physical schema.

## Generate the physical relationship diagram after successful final deployment

Run these **read-only** SQL queries in the PostgreSQL/Supabase SQL editor. They return metadata only, not attendee records, contact details, tokens, passwords, payment data or other operational values. Do not run a schema reset. The first query should report 55 base tables and 30 migrations for the R2 release.

```sql
SELECT
  (SELECT count(*) FROM pg_catalog.pg_tables WHERE schemaname = 'public') AS public_base_tables,
  (SELECT count(*) FROM public.migrations) AS applied_migrations;
```

This query emits one Mermaid flowchart containing all physical public tables and every foreign key between them. Copy the single result cell into a Mermaid code block in the project documentation or a compatible diagram editor. Arrow direction is referencing table to referenced table. Constraint names distinguish multiple foreign keys; this overview is not a cardinality or full column diagram.

```sql
WITH tables AS (
  SELECT c.oid, c.relname AS name
  FROM pg_catalog.pg_class c
  JOIN pg_catalog.pg_namespace n ON n.oid = c.relnamespace
  WHERE n.nspname = 'public' AND c.relkind IN ('r','p')
), lines AS (
  SELECT 0 AS section, '' AS sort_key, 'flowchart LR' AS line
  UNION ALL
  SELECT 1, name, format('    %s["%s"]', name, name) FROM tables
  UNION ALL
  SELECT 2, x.name || '.' || fk.conname,
    format('    %s -->|%s| %s', x.name, fk.conname, y.name)
  FROM pg_catalog.pg_constraint fk
  JOIN tables x ON x.oid = fk.conrelid
  JOIN tables y ON y.oid = fk.confrelid
  WHERE fk.contype = 'f'
)
SELECT string_agg(line, chr(10) ORDER BY section, sort_key) AS mermaid
FROM lines;
```

## Full physical data dictionary

Column name, type and nullability are catalog-derived, not guessed from historical diagrams.

```sql
SELECT table_name, ordinal_position, column_name, data_type,
       character_maximum_length, numeric_precision, numeric_scale,
       is_nullable, is_identity, is_generated
FROM information_schema.columns c
WHERE table_schema = 'public'
  AND EXISTS (SELECT 1 FROM pg_catalog.pg_tables t
              WHERE t.schemaname = c.table_schema AND t.tablename = c.table_name)
ORDER BY table_name, ordinal_position;
```

Primary, foreign, unique and check constraints (including composite column definitions):

```sql
SELECT t.relname AS table_name, k.conname AS constraint_name,
       CASE k.contype WHEN 'p' THEN 'PRIMARY KEY' WHEN 'f' THEN 'FOREIGN KEY'
       WHEN 'u' THEN 'UNIQUE' WHEN 'c' THEN 'CHECK' ELSE k.contype::text END AS kind,
       pg_catalog.pg_get_constraintdef(k.oid) AS definition
FROM pg_catalog.pg_constraint k
JOIN pg_catalog.pg_class t ON t.oid = k.conrelid
JOIN pg_catalog.pg_namespace n ON n.oid = t.relnamespace
WHERE n.nspname = 'public' AND k.contype IN ('p','f','u','c')
ORDER BY t.relname, k.contype, k.conname;
```

Record the actual final catalog alongside the logical ERD for submission. R2 includes the expected inventory and a reproducible generator, not a claim that a new production catalog has already been captured. No separate database tables are created to generate documentation.
