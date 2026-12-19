<?php

namespace App\Services;

/** A booking change that isn't allowed; the message is safe to show to the customer. */
class BookingChangeException extends \RuntimeException {}
