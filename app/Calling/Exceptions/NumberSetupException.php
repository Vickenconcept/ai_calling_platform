<?php

namespace App\Calling\Exceptions;

use RuntimeException;

/** Getting or removing a number was refused. The message is written for the customer. */
class NumberSetupException extends RuntimeException {}
