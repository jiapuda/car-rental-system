<?php

// Rental operations are restricted to the administrator.
// This former cashier page is intentionally disabled.

http_response_code(403);

exit('Access denied.');