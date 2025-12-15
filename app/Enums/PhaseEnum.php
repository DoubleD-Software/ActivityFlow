<?php

namespace App\Enums;

enum PhaseEnum: string
{
    case Phase1 = 'Phase1';
    case Tallying = 'Tallying';
    case Phase2 = 'Phase2';
    case Idle = 'Idle';
}
