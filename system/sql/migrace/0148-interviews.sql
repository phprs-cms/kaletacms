-- 4.0.8: interviews of job applications (Core\Interviews). Times are the clock on the wall of the site, like ka_bookings.
-- The DROPs are on purpose: this migration runs again only after a backup from before 4.0.8 was restored (or an update was
-- cut off before anything was planned). Such a restore replaces ka_applications but leaves these two tables with rows whose
-- application numbers are given out again: an old interview would show on another applicant.
DROP TABLE IF EXISTS ka_interview_people;
DROP TABLE IF EXISTS ka_interviews;

CREATE TABLE ka_interviews (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    application_id INT UNSIGNED NOT NULL,
    starts_at      DATETIME NOT NULL,                                  -- site time zone, never converted
    ends_at        DATETIME NOT NULL,                                  -- start + the length
    place          VARCHAR(200) NOT NULL DEFAULT '',                   -- seen by every colleague taking part: never the applicant's name
    video_url      VARCHAR(500) NOT NULL DEFAULT '',                   -- https only
    status         VARCHAR(10) CHARACTER SET ascii NOT NULL DEFAULT 'planned',   -- planned | cancelled
    uid            CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,      -- random; UID of the calendar file, never changes
    organizer      VARCHAR(190) NOT NULL DEFAULT '',                   -- ORGANIZER of the calendar file, set by the first e-mail, then fixed
    sequence       INT UNSIGNED NOT NULL DEFAULT 0,                    -- +1 with each change of time, length, place, link and with the cancellation
    known_sequence INT UNSIGNED NULL,                                  -- the sequence the applicant certainly knows; NULL = nothing
    told_count     INT UNSIGNED NOT NULL DEFAULT 0,                    -- counter that claims a sending; only grows
    told_sequence  INT UNSIGNED NULL,                                  -- the sequence of the last telling
    told_state     VARCHAR(10) CHARACTER SET ascii NULL,               -- last telling: queued | sent | failed | known; NULL = none or withdrawn
    told_mail_id   INT UNSIGNED NULL,                                  -- ka_posta.idp (no foreign key: the log is cleaned)
    told_at        DATETIME NULL,
    told_by        INT UNSIGNED NULL,                                  -- who sent it: told when it was not delivered
    created_by     INT UNSIGNED NULL,
    created_at     DATETIME NOT NULL,
    updated_at     DATETIME NOT NULL,
    cancelled_at   DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY ux_interviews_uid (uid),
    KEY ix_interviews_application (application_id, starts_at),
    KEY ix_interviews_start (status, starts_at),
    CONSTRAINT fk_interviews_application FOREIGN KEY (application_id) REFERENCES ka_applications (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

-- The colleagues taking part. An id of its own: Core\RestoreLedger::SENT_FLAGS needs one id column.
CREATE TABLE ka_interview_people (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    interview_id INT UNSIGNED NOT NULL,
    user_id      INT UNSIGNED NOT NULL,                                -- ka_uzivatele.idu, no foreign key: a removed account shows as "(former user)"
    reminded_for DATETIME NULL,                                        -- the start this person was reminded of; a moved interview reminds again
    PRIMARY KEY (id),
    UNIQUE KEY ux_interview_people (interview_id, user_id),
    KEY ix_interview_people_user (user_id),
    CONSTRAINT fk_interview_people_interview FOREIGN KEY (interview_id) REFERENCES ka_interviews (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;
