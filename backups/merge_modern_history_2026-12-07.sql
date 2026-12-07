-- ============================================================
-- Merge 1800-2026 history data from the online dump into myapp.
-- Source : history_dump_full_1207  (restored from the .sql the user supplied)
-- Target : myapp                   (local, richer in entities/places/works)
-- Policy : INSERT only. No existing local row is updated or deleted.
--          Duplicate detection uses external_id, with name/title fallback
--          for legacy rows that have no external_id.
-- ============================================================

START TRANSACTION;

-- 1. Source references (provenance for the new events)
INSERT INTO myapp.source_references
  (external_id, title, author, publisher, publish_year, source_type, url, access_notes,
   referenceable_type, referenceable_id, status, created_at, updated_at, deleted_at)
SELECT d.external_id, d.title, d.author, d.publisher, d.publish_year, d.source_type, d.url, d.access_notes,
       d.referenceable_type, d.referenceable_id, d.status, d.created_at, d.updated_at, d.deleted_at
FROM history_dump_full_1207.source_references d
JOIN (SELECT MIN(id) AS id FROM history_dump_full_1207.source_references GROUP BY external_id, title) u
  ON u.id = d.id
WHERE NOT EXISTS (
  SELECT 1 FROM myapp.source_references l
  WHERE (d.external_id IS NOT NULL AND l.external_id = d.external_id)
     OR (d.external_id IS NULL AND l.external_id IS NULL AND l.title = d.title)
);

-- 2. Political entities referenced by the new records
INSERT INTO myapp.political_entities
  (external_id, name, name_en, type, civilization_id, region_id, start_year, end_year, description,
   sort_order, status, created_at, updated_at, deleted_at, capital, predecessor_id, successor_id, confidence_level)
SELECT d.external_id, d.name, d.name_en, d.type, NULL,
       (SELECT l.id FROM myapp.regions l
         WHERE l.external_id = (SELECT dr.external_id FROM history_dump_full_1207.regions dr WHERE dr.id = d.region_id)
         LIMIT 1),
       d.start_year, d.end_year, d.description, d.sort_order, d.status,
       d.created_at, d.updated_at, d.deleted_at, d.capital, NULL, NULL, d.confidence_level
FROM history_dump_full_1207.political_entities d
WHERE NOT EXISTS (
  SELECT 1 FROM myapp.political_entities l
  WHERE (d.external_id IS NOT NULL AND l.external_id = d.external_id)
     OR (d.external_id IS NULL AND l.external_id IS NULL AND l.name = d.name)
);

-- 2b. Fill predecessor/successor links only where they are currently blank
UPDATE myapp.political_entities l
JOIN (
  SELECT d.external_id AS eid, p.external_id AS pred_eid, s.external_id AS succ_eid
  FROM history_dump_full_1207.political_entities d
  LEFT JOIN history_dump_full_1207.political_entities p ON p.id = d.predecessor_id
  LEFT JOIN history_dump_full_1207.political_entities s ON s.id = d.successor_id
) m ON m.eid = l.external_id
LEFT JOIN myapp.political_entities lp ON lp.external_id = m.pred_eid
LEFT JOIN myapp.political_entities ls ON ls.external_id = m.succ_eid
SET l.predecessor_id = IFNULL(l.predecessor_id, lp.id),
    l.successor_id = IFNULL(l.successor_id, ls.id)
WHERE l.predecessor_id IS NULL OR l.successor_id IS NULL;

-- 3. People referenced by the new events
INSERT INTO myapp.historical_people
  (external_id, name, original_name, other_names, alternative_names, name_en, gender,
   civilization_id, political_entity_id, birth_year, death_year, birth_place_id, death_place_id,
   birth_year_precision, death_year_precision, birth_place, birth_latitude, birth_longitude,
   activity_locations, occupation, category, summary, biography, portrait_asset_id,
   importance, view_count, sort_order, status, created_at, updated_at, deleted_at, confidence_level)
SELECT d.external_id, d.name, d.original_name, d.other_names, d.alternative_names, d.name_en, d.gender, NULL,
       (SELECT l.id FROM myapp.political_entities l
         WHERE l.external_id = (SELECT x.external_id FROM history_dump_full_1207.political_entities x WHERE x.id = d.political_entity_id)
         LIMIT 1),
       d.birth_year, d.death_year,
       (SELECT l.id FROM myapp.historical_places l
         WHERE l.external_id = (SELECT x.external_id FROM history_dump_full_1207.historical_places x WHERE x.id = d.birth_place_id)
         LIMIT 1),
       (SELECT l.id FROM myapp.historical_places l
         WHERE l.external_id = (SELECT x.external_id FROM history_dump_full_1207.historical_places x WHERE x.id = d.death_place_id)
         LIMIT 1),
       d.birth_year_precision, d.death_year_precision, d.birth_place, d.birth_latitude, d.birth_longitude,
       d.activity_locations, d.occupation, d.category, d.summary, d.biography, NULL,
       d.importance, d.view_count, d.sort_order, d.status, d.created_at, d.updated_at, d.deleted_at, d.confidence_level
FROM history_dump_full_1207.historical_people d
WHERE NOT EXISTS (
  SELECT 1 FROM myapp.historical_people l
  WHERE (d.external_id IS NOT NULL AND l.external_id = d.external_id)
     OR (d.external_id IS NULL AND l.external_id IS NULL AND l.name = d.name)
);

-- 4. Events in 1800-2026 that do not exist locally (deduped by title + start_year)
INSERT INTO myapp.historical_events
  (external_id, title, title_en, event_type, period_id, political_entity_id,
   start_year, start_month, start_day, end_year, end_month, end_day,
   year_precision, date_controversy, location_name, latitude, longitude, place_id,
   summary, detail, background, consequence, importance, view_count, sort_order, status,
   created_at, updated_at, deleted_at, confidence_level, controversy_note, is_representative_location)
SELECT d.external_id, d.title, d.title_en, d.event_type,
       (SELECT l.id FROM myapp.historical_periods l
         WHERE l.external_id = (SELECT x.external_id FROM history_dump_full_1207.historical_periods x WHERE x.id = d.period_id)
         LIMIT 1),
       (SELECT l.id FROM myapp.political_entities l
         WHERE l.external_id = (SELECT x.external_id FROM history_dump_full_1207.political_entities x WHERE x.id = d.political_entity_id)
         LIMIT 1),
       d.start_year, d.start_month, d.start_day, d.end_year, d.end_month, d.end_day,
       d.year_precision, d.date_controversy, d.location_name, d.latitude, d.longitude,
       (SELECT l.id FROM myapp.historical_places l
         WHERE l.external_id = (SELECT x.external_id FROM history_dump_full_1207.historical_places x WHERE x.id = d.place_id)
         LIMIT 1),
       d.summary, d.detail, d.background, d.consequence, d.importance, d.view_count, d.sort_order, d.status,
       d.created_at, d.updated_at, d.deleted_at, d.confidence_level, d.controversy_note, d.is_representative_location
FROM history_dump_full_1207.historical_events d
JOIN (
  SELECT MIN(dd.id) AS id
  FROM history_dump_full_1207.historical_events dd
  WHERE dd.start_year BETWEEN 1800 AND 2026
    AND NOT EXISTS (
      SELECT 1 FROM myapp.historical_events l
      WHERE l.external_id = dd.external_id
         OR (l.title = dd.title AND l.start_year = dd.start_year))
  GROUP BY dd.title, dd.start_year
) c ON c.id = d.id;

-- 5. Region links for the newly imported events
INSERT INTO myapp.event_regions (event_id, region_id, created_at, updated_at)
SELECT x.event_id, x.region_id, x.created_at, x.updated_at
FROM (
  SELECT le.id AS event_id,
         (SELECT l.id FROM myapp.regions l
           WHERE l.external_id = (SELECT dr.external_id FROM history_dump_full_1207.regions dr WHERE dr.id = er.region_id)
           LIMIT 1) AS region_id,
         er.created_at, er.updated_at
  FROM history_dump_full_1207.event_regions er
  JOIN history_dump_full_1207.historical_events de ON de.id = er.event_id
  JOIN myapp.historical_events le ON le.external_id = de.external_id
  WHERE de.start_year BETWEEN 1800 AND 2026
) x
WHERE x.region_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM myapp.event_regions lr WHERE lr.event_id = x.event_id AND lr.region_id = x.region_id);

-- 6. People links for the newly imported events
INSERT INTO myapp.event_people (event_id, person_id, role, importance, created_at, updated_at)
SELECT x.event_id, x.person_id, x.role, x.importance, x.created_at, x.updated_at
FROM (
  SELECT le.id AS event_id,
         COALESCE(
           (SELECT l.id FROM myapp.historical_people l
             WHERE l.external_id = (SELECT dp.external_id FROM history_dump_full_1207.historical_people dp WHERE dp.id = ep.person_id)
             LIMIT 1),
           (SELECT l.id FROM myapp.historical_people l
             WHERE l.external_id IS NULL
               AND l.name = (SELECT dp.name FROM history_dump_full_1207.historical_people dp WHERE dp.id = ep.person_id)
             LIMIT 1)) AS person_id,
         ep.role, ep.importance, ep.created_at, ep.updated_at
  FROM history_dump_full_1207.event_people ep
  JOIN history_dump_full_1207.historical_events de ON de.id = ep.event_id
  JOIN myapp.historical_events le ON le.external_id = de.external_id
  WHERE de.start_year BETWEEN 1800 AND 2026
) x
WHERE x.person_id IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM myapp.event_people lp WHERE lp.event_id = x.event_id AND lp.person_id = x.person_id);

-- 7a. Source links for events
INSERT INTO myapp.entity_sources (entity_type, entity_id, source_reference_id, note, verified, created_at, updated_at)
SELECT 'event', le.id, ls.id, es.note, es.verified, es.created_at, es.updated_at
FROM history_dump_full_1207.entity_sources es
JOIN history_dump_full_1207.historical_events de ON de.id = es.entity_id AND es.entity_type = 'event'
JOIN myapp.historical_events le ON le.external_id = de.external_id
JOIN history_dump_full_1207.source_references ds ON ds.id = es.source_reference_id
JOIN myapp.source_references ls
  ON (ds.external_id IS NOT NULL AND ls.external_id = ds.external_id)
  OR (ds.external_id IS NULL AND ls.external_id IS NULL AND ls.title = ds.title)
WHERE de.start_year BETWEEN 1800 AND 2026
  AND NOT EXISTS (SELECT 1 FROM myapp.entity_sources x
                  WHERE x.entity_type = 'event' AND x.entity_id = le.id AND x.source_reference_id = ls.id);

-- 7b. Source links for people
INSERT INTO myapp.entity_sources (entity_type, entity_id, source_reference_id, note, verified, created_at, updated_at)
SELECT 'person', lp.id, ls.id, es.note, es.verified, es.created_at, es.updated_at
FROM history_dump_full_1207.entity_sources es
JOIN history_dump_full_1207.historical_people dp ON dp.id = es.entity_id AND es.entity_type = 'person'
JOIN myapp.historical_people lp ON lp.external_id = dp.external_id
JOIN history_dump_full_1207.source_references ds ON ds.id = es.source_reference_id
JOIN myapp.source_references ls
  ON (ds.external_id IS NOT NULL AND ls.external_id = ds.external_id)
  OR (ds.external_id IS NULL AND ls.external_id IS NULL AND ls.title = ds.title)
WHERE NOT EXISTS (SELECT 1 FROM myapp.entity_sources x
                  WHERE x.entity_type = 'person' AND x.entity_id = lp.id AND x.source_reference_id = ls.id);

-- 7c. Source links for political entities
INSERT INTO myapp.entity_sources (entity_type, entity_id, source_reference_id, note, verified, created_at, updated_at)
SELECT 'political_entity', le.id, ls.id, es.note, es.verified, es.created_at, es.updated_at
FROM history_dump_full_1207.entity_sources es
JOIN history_dump_full_1207.political_entities de ON de.id = es.entity_id AND es.entity_type = 'political_entity'
JOIN myapp.political_entities le ON le.external_id = de.external_id
JOIN history_dump_full_1207.source_references ds ON ds.id = es.source_reference_id
JOIN myapp.source_references ls
  ON (ds.external_id IS NOT NULL AND ls.external_id = ds.external_id)
  OR (ds.external_id IS NULL AND ls.external_id IS NULL AND ls.title = ds.title)
WHERE NOT EXISTS (SELECT 1 FROM myapp.entity_sources x
                  WHERE x.entity_type = 'political_entity' AND x.entity_id = le.id AND x.source_reference_id = ls.id);

COMMIT;
