<?php

namespace Kindaw\Modboard\Services\Providers;

use Kindaw\Modboard\Exceptions\ModboardException;

/** A mod site could not be reached or answered with an error. Never carries the API key. */
class ProviderException extends ModboardException {}
