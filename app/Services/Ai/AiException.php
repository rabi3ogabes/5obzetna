<?php

namespace App\Services\Ai;

use RuntimeException;

/** An AI request failed. The message is safe to show to the admin (it never contains a key). */
class AiException extends RuntimeException {}
