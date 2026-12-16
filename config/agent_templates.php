<?php

/*
| Ready-made starting points for an agent. They only fill the form: everything can be changed.
| {{agent_name}} and {{business_name}} are filled in when the call is made.
*/
return [
    'receptionist' => [
        'label' => 'Receptionist',
        'use_case' => 'receptionist',
        'objective' => 'Answer the caller, help with what you know about the business, and take their name, number and message when you cannot.',
        'opening_line' => 'Hello, this is {{agent_name}} at {{business_name}}. How can I help you?',
        'questions' => ['May I have your name?', 'What is the call about?', 'What is the best number to reach you on?'],
    ],
    'lead_qualifier' => [
        'label' => 'Qualify leads',
        'use_case' => 'lead_qualifier',
        'objective' => 'Find out whether the person is interested and a good fit, and agree the next step.',
        'opening_line' => 'Hello, this is {{agent_name}} calling for {{business_name}}. Do you have a quick minute?',
        'questions' => ['Are you looking for this at the moment?', 'When would you want to start?', 'Who else is involved in deciding?'],
    ],
    'appointment_setter' => [
        'label' => 'Book appointments',
        'use_case' => 'appointment_setter',
        'objective' => 'Agree a day and time for an appointment and repeat it back to confirm. Say the team will confirm it.',
        'opening_line' => 'Hello, this is {{agent_name}} from {{business_name}}. I am calling to arrange an appointment. Is now a good time?',
        'questions' => ['Which day suits you best?', 'Morning or afternoon?'],
    ],
    'reminder' => [
        'label' => 'Appointment reminder',
        'use_case' => 'reminder',
        'objective' => 'Remind the person of their upcoming appointment and find out whether they will attend or need to move it.',
        'opening_line' => 'Hello, this is {{agent_name}} from {{business_name}} with a quick reminder about your appointment.',
        'questions' => ['Will you be able to make it?', 'If not, which day would suit you instead?'],
    ],
    'payment_reminder' => [
        'label' => 'Payment reminder',
        'use_case' => 'payment_reminder',
        'objective' => 'Politely remind the person that a payment is due and ask when they expect to pay. Never pressure or threaten, and never ask for card or bank details.',
        'opening_line' => 'Hello, this is {{agent_name}} from {{business_name}}. Is this a good moment for a quick word about your account?',
        'questions' => ['When do you expect to make the payment?', 'Is there a problem we should know about?'],
    ],
    'survey' => [
        'label' => 'Survey and feedback',
        'use_case' => 'survey',
        'objective' => 'Collect short, honest feedback and thank the person for it.',
        'opening_line' => 'Hello, this is {{agent_name}} from {{business_name}}. Could I ask you two quick questions about your experience?',
        'questions' => ['How would you rate your experience out of ten?', 'What could we do better?'],
    ],
    'custom' => [
        'label' => 'Start from blank',
        'use_case' => 'custom',
        'objective' => '',
        'opening_line' => '',
        'questions' => [],
    ],
];
