# Deployment notes

## Search index settings (after every deploy that changes `config/scout.php`)
Meilisearch keeps filterable/sortable attributes as index settings, so push them and rebuild the index:

```
php artisan scout:sync-index-settings
php artisan scout:import "App\Domain\Catalog\Models\Product"
```

Task 12 added `weighted_rating` to the sortable attributes (the `rated` sort uses it). Until the settings are synced and the index is rebuilt, the `rated` sort on Meilisearch will error or ignore it, and indexed products lack `weighted_rating`.

## Scheduler and queues
`php artisan schedule:work` (or cron `schedule:run`) must run: nightly `community:reconcile-votes` (03:30) and `community:recalc-ratings` (03:45). Queue workers (Horizon) must run the debounced `ReindexProductVotes` job.
