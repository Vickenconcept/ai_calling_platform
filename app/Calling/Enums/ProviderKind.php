<?php

namespace App\Calling\Enums;

enum ProviderKind: string
{
    case VoiceAgent = 'voice_agent';
    case Telephony = 'telephony';
}
