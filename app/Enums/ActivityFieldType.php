<?php

namespace App\Enums;

enum ActivityFieldType: string
{
    case Text = 'Text';
    case Number = 'Number';
    case Textarea = 'Textarea';
    case Select = 'Select';
    case Boolean = 'Boolean';
}
