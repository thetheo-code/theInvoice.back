.PHONY: test run-dev

test:
	php artisan test --compact

run-dev:
	composer install
	composer run dev
