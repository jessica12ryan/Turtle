<?php

// Fixture for tests/Unit/ViewTest.php: a view variable named "content" must
// not shadow the rendered view passed to the layout.
echo 'RENDERED:' . ($content ?? 'MISSING');
