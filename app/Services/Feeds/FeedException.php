<?php

namespace App\Services\Feeds;

use RuntimeException;

// Messages are visible to administrators. Never include credentials or response bodies.
final class FeedException extends RuntimeException {}
