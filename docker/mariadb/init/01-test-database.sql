-- Runs only on the first start (empty data directory).
-- Allows the app user to create the "app_test*" test database(s).
GRANT ALL PRIVILEGES ON `app\_test%`.* TO 'app'@'%';
