<?php

declare(strict_types=1);

// intentional: PHPStan cannot include a folder. Reading it here means a new exception is a new file and edits no shared list.
return ['includes' => glob(__DIR__ . '/exceptions/*.neon')];
