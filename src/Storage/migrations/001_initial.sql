-- Roadmap §7. Dates are ISO-8601 UTC strings (D6). Derived values (ages, fossils) are computed at query time.

CREATE TABLE digs (
    id              INTEGER PRIMARY KEY,
    head_commit     TEXT NOT NULL,
    status          TEXT NOT NULL,          -- running | finished | failed
    started_at      TEXT NOT NULL,
    finished_at     TEXT
);

CREATE TABLE commits (
    id              INTEGER PRIMARY KEY,
    hash            TEXT NOT NULL UNIQUE,
    author_name     TEXT NOT NULL,
    author_email    TEXT NOT NULL,
    committed_at    TEXT NOT NULL,          -- author date (D6)
    message         TEXT                    -- subject only (D8)
);

CREATE TABLE files (
    id              INTEGER PRIMARY KEY,
    path            TEXT NOT NULL UNIQUE,
    line_count      INTEGER NOT NULL,
    change_count    INTEGER NOT NULL DEFAULT 0   -- churn (D7)
);

CREATE TABLE line_ages (
    file_id         INTEGER NOT NULL REFERENCES files(id),
    line_number     INTEGER NOT NULL,
    commit_id       INTEGER NOT NULL REFERENCES commits(id),
    PRIMARY KEY (file_id, line_number)
);

CREATE TABLE artifacts (
    id              INTEGER PRIMARY KEY,
    file_id         INTEGER NOT NULL REFERENCES files(id),
    kind            TEXT NOT NULL,          -- class | interface | trait | enum | function | method
    fqn             TEXT NOT NULL COLLATE NOCASE,   -- Acme\Billing\Invoice::total (D10)
    start_line      INTEGER NOT NULL,
    end_line        INTEGER NOT NULL,
    born_at         TEXT,
    last_changed_at TEXT,
    author_count    INTEGER
);

CREATE TABLE artifact_references (
    id               INTEGER PRIMARY KEY,
    from_artifact_id INTEGER REFERENCES artifacts(id),
    to_fqn           TEXT NOT NULL COLLATE NOCASE,  -- D11
    kind             TEXT NOT NULL          -- call | new | static | extends | implements | type_hint | dynamic | string
);

CREATE INDEX idx_refs_to ON artifact_references(to_fqn);
CREATE INDEX idx_artifacts_fqn ON artifacts(fqn);
