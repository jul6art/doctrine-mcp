<?php

declare(strict_types=1);

namespace Jul6Art\DoctrineMcp\Integration;

enum IntegrationState: string
{
    case Active = 'active';
    case NotInstalled = 'not_installed';
    case NotRegistered = 'not_registered';
    case NotConfigured = 'not_configured';
    case Disabled = 'disabled';
}
