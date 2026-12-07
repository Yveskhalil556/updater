<?php

namespace Yveskhalil556\Updater\Sources;

use Yveskhalil556\Updater\Support\Release;

interface UpdateSource
{
    /** Short description shown on the update page. */
    public function label(): string;

    /** The newest available release, or null when there is none. */
    public function latest(): ?Release;
}
