<?php

declare(strict_types=1);

namespace Tests\Advanced\ContactForms;

/**
 * What goes wrong in one delivery of a contact form job. The first case is a delivery with no fault, so failing histories shrink towards it.
 */
enum Fault: int
{
    case None = 0;

    case HelpScoutDownAtSearch = 1;

    case HelpScoutDownAtCreate = 2;

    case ReplyLostAtCreate = 3;

    case WorkerDiesBeforeSearch = 4;

    case WorkerDiesAfterSearch = 5;

    case WorkerDiesBeforeCreate = 6;

    case WorkerDiesAfterCreate = 7;

    case WorkerDiesBeforeSave = 8;

    case WorkerDiesAfterSave = 9;

    case DeliveredBeforeDue = 10;
}
