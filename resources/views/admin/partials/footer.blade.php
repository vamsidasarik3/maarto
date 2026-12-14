<footer class="admin-footer d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
    <div>&copy; {{ date('Y') }} <strong>{{ config('app.name', 'Maarto') }}</strong>. All rights reserved.</div>
    <div class="text-muted">Laravel {{ app()->version() }} &middot; {{ config('app.timezone') }}</div>
</footer>
