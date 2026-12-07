<?php

namespace App\Import;

use RuntimeException;

/** The uploaded file cannot be read as a Word document. Messages are shown to the user. */
class InvalidDocument extends RuntimeException {}
