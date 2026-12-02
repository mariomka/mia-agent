<?php

declare(strict_types=1);

return [
    'parameters' => [
        'parallel' => [
            'maximumNumberOfProcesses' => (int) (getenv('CHECK_PROCESSES') ?: 8),
        ],
    ],
];
