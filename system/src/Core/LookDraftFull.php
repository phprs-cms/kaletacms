<?php

declare(strict_types=1);

namespace Kaleta\Core;

/** 4.0.2: a change that would not fit in the draft look (Look::DRAFT_LENGTH); nothing of it was written. MCP reports it, Admin\Module shows it. */
final class LookDraftFull extends \DomainException
{
    public const string TEXT = 'The change does not fit in the draft look (64 kB at most), so it was not saved. Publish or discard the draft and try again, or make the change smaller.';

    public function __construct()
    {
        parent::__construct(self::TEXT);
    }
}
