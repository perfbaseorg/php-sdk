<?php

/** Stand-ins for the functions of an extension that has events and pauses. */

/** @param array<array-key, mixed> $data */
function perfbase_event(string $name, array $data = []): bool
{
    $GLOBALS['perfbase_calls'][] = ['event', $name, $data];
    return true;
}

function perfbase_pause(): bool
{
    $GLOBALS['perfbase_calls'][] = ['pause'];
    return true;
}

function perfbase_resume(): bool
{
    $GLOBALS['perfbase_calls'][] = ['resume'];
    return true;
}
