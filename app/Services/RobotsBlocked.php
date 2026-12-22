<?php

namespace App\Services;

use RuntimeException;

/** The source site's robots.txt disallows the URL: the import is skipped, not failed. */
class RobotsBlocked extends RuntimeException {}
