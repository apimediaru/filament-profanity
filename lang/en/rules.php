<?php

return [
    'model' => 'profanity rule',
    'plural_model' => 'profanity rules',
    'rule_section' => 'Rule',
    'effect' => 'Effect',
    'pattern' => 'Pattern',
    'pattern_type' => 'Pattern type',
    'types' => [
        'exact' => 'Exact match',
        'wildcard' => 'Wildcard (*)',
        'regex' => 'Regular expression',
    ],
    'active' => 'Active',
    'note' => 'Note',
    'author' => 'Author',
    'created_at' => 'Created at',
    'validation' => 'Validation',
    'invalid' => 'Invalid, not applied',
    'activate' => 'Activate',
    'deactivate' => 'Deactivate',
    'activity_updated' => 'Rule activity updated',
    'restore_conflict' => 'A live rule with this pattern already exists: #:id',
    'restore_trashed' => 'Restore rule from trash',
    'restore_only_trashed' => 'Only records in the trash can be restored.',
];
