<?php

namespace App\Calling\Exceptions;

use RuntimeException;

/** The agent is still needed. The message is written for the customer. */
class AgentInUseException extends RuntimeException {}
