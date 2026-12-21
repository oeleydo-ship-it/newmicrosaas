<?php

namespace App\Domain\Content\Automation\Ai;

/** The run was cancelled or already finished elsewhere: stop quietly, before spending anything more. */
class RunStopped extends \RuntimeException {}
