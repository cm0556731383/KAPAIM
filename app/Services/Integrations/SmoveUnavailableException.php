<?php

namespace App\Services\Integrations;

use RuntimeException;

/** Smove can't take requests now (down, blocking us, quota used up) — worth trying again later, unlike a request it refused. */
class SmoveUnavailableException extends RuntimeException {}
