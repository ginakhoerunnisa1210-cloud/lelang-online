<?php
return [
  'db_host' => getenv('DB_HOST') ?: 'localhost',
  'db_name' => getenv('DB_NAME') ?: '',
  'db_user' => getenv('DB_USER') ?: '',
  'db_pass' => getenv('DB_PASS') ?: '',
  'admin_password' => getenv('ADMIN_PASSWORD') ?: '',
];
