# Static checks

PHP could not be executed against a real framework install while this was built (Packagist was unreachable), so these dependency-free scripts were written to catch the mistakes `php -l` cannot. Run all four after every change. All four passed at handoff time except where HANDOFF.md says otherwise.

    php tools/static-checks/psr4check.php . 'App\=app' 'Database\Factories\=database/factories' 'Database\Seeders\=database/seeders' 'Tests\=tests'
    php tools/static-checks/refcheck.php .      # every App\/Database\/Tests\ class reference resolves to a real file
    php tools/static-checks/wiring.php .        # every Inertia::render() page has a .jsx file; every route -> [Controller::class,'method'] exists
    php tools/static-checks/routenames.php .    # every route('a.b.c') used in app/ tests/ views/ is defined in routes/

They are not a substitute for `php artisan test`. Run that first, the moment Composer works.
