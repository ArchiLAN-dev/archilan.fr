<?php

declare(strict_types=1);

namespace App\GameSelection\Application\Query;

/** Story 57.2: how a member's IGDB search went. */
enum MemberIgdbSearchStatus: string
{
    case Found = 'found';
    /** Fewer than two characters once trimmed: nothing is asked of IGDB. */
    case QueryTooShort = 'query_too_short';
    /** The member's allowance is spent (IgdbSearchQuotaInterface). */
    case Limited = 'limited';
    /** IGDB failed or refused; the member sees an empty list and a readable message, never a 500. */
    case Unavailable = 'unavailable';
}
