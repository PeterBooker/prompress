# PromPress

PromPress is a WordPress plugin which allows you to monitor your install with Prometheus.

Please create an issue with ideas for new metrics or problems with existing metrics.

## Dependencies

* [Prometheus](https://github.com/prometheus/prometheus)

## Requirements

* [PHP](https://github.com/php/php-src) 8.2
* [WordPress](https://github.com/WordPress/WordPress) 6.1
* [Redis](https://github.com/redis/redis)

## Prometheus Config

Here is an example Prometheus config for monitoring a site with this plugin active:

```yml
  - job_name: 'wordpress'
    scrape_interval: 15s
    metrics_path: /wp-json/prompress/v1/metrics
    static_configs:
      - targets:
        - 'domain.com'
```

As you can see, we use the WP REST API to expose the metrics endpoint, so you must set `metrics_path`.

## Redis Config

Metrics are stored in Redis, configured with the `WP_REDIS_HOST`, `WP_REDIS_PORT`, `WP_REDIS_PASSWORD` and `WP_REDIS_DATABASE` constants, or the `prompress_redis_options` filter.

Keys are prefixed with a hash of the database host, database name and table prefix, so installs and multisite sites sharing a Redis server stay separate. Define `WP_CACHE_KEY_SALT` to separate installs that share all three, or override the prefix with the `prompress_redis_prefix` filter.

## Plugin Setup

The plugin currently contains an options page under the `Settings` menu in the WordPress admin dashboard.

It lets you toggle monitoring on/off, choose which metrics to collect, and require a token for the metrics endpoint.

New installs require a token from the start: activation turns authentication on and generates a random token, which you can copy or change on that page. Sites that already used PromPress keep their settings.

## What do you monitor?

Currently, these are the metrics we create:

`remote_requests_duration_milliseconds` (histogram)
Tracks the duration of remote requests.

`queries_duration_seconds` (histogram)
Tracks the duration of database queries.

`posts_total` (gauge)
Tracks the total number of posts.

This list will be expanded over time.

## Development

There is a `docker-compose.yml` in the root (and config files in `/.docker`) which help setup a local development environment. However, it currently requires some manual steps- see the `/local` directory to get it running fully.

## Contributions

Feel free to create issues and pull requests.
