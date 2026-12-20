<?php

namespace App\Http\Controllers\Calling;

use App\Calling\Calls\CallEventProcessor;
use App\Calling\Data\CallState;
use App\Calling\Data\ParsedEvent;
use App\Calling\Enums\CallEventType;
use App\Calling\Enums\CallStatus;
use App\Calling\Providers\Telephony\AfricasTalkingTelephonyProvider;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Africa's Talking calls this when a call we placed is answered (isActive=1) and again when it ends
 * (isActive=0). It does not sign these requests, so a call is only acted on when its session id is one
 * we placed ourselves a moment ago.
 */
class AfricasTalkingCallbackController extends Controller
{
    public function __invoke(Request $request, CallEventProcessor $events): Response
    {
        $session = (string) $request->input('sessionId');
        $key = AfricasTalkingTelephonyProvider::bridgeKey($session);
        $bridge = $session !== '' ? Cache::get($key) : null;

        if (! is_array($bridge)) {
            return $this->xml('<Reject/>');
        }

        if ((string) $request->input('isActive') === '1') {
            Cache::put($key, ['answered' => true] + $bridge, now()->addMinutes(30));

            return $this->xml(sprintf(
                '<Dial phoneNumbers="%s" callerId="%s" record="false" maxDuration="%d"/>',
                e($bridge['sip_uri']), e($bridge['from']), $bridge['seconds'],
            ));
        }

        // The call is over. If it was never answered the voice service will not hear of it, so close it here.
        Cache::forget($key);
        if (! $bridge['answered']) {
            $events->process(new ParsedEvent(
                "africastalking:unanswered:{$bridge['call_id']}", CallEventType::Ended, $bridge['call_id'], [],
                new CallState($bridge['call_id'], CallStatus::Completed, 'dial_no_answer', 0),
            ));
        }

        return response('', 200);
    }

    private function xml(string $actions): Response
    {
        return response('<?xml version="1.0" encoding="UTF-8"?><Response>'.$actions.'</Response>', 200, ['Content-Type' => 'application/xml']);
    }
}
