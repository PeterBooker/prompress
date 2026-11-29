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

### Authentication

When authentication is enabled under `Settings > PromPress`, Prometheus must send the token. Use the `X-PromPress-Token` header (Prometheus 2.55 or later):

```yml
  - job_name: 'wordpress'
    metrics_path: /wp-json/prompress/v1/metrics
    http_headers:
      X-PromPress-Token:
        secrets: ['your-token']
    static_configs:
      - targets:
        - 'domain.com'
```

Or send it as a Bearer token, which works with any Prometheus version:

```yml
    authorization:
      type: Bearer
      credentials: 'your-token'
```

Prefer the header if the site runs a plugin that handles Bearer tokens itself, such as JWT authentication, because that plugin may reject the request before PromPress sees it.

## Redis Config

Metrics are stored in Redis. By default the connection reads the same `WP_REDIS_HOST`, `WP_REDIS_PORT`, `WP_REDIS_PASSWORD`, `WP_REDIS_TIMEOUT`, `WP_REDIS_READ_TIMEOUT`, `WP_REDIS_PERSISTENT` and `WP_REDIS_DATABASE` constants as most Redis object cache plugins.

To keep metrics on a separate Redis server, use the `prompress_redis_options` filter:

```php
add_filter( 'prompress_redis_options', function ( array $options ): array {
	$options['host']     = 'redis-metrics.internal';
	$options['port']     = 6380;
	$options['password'] = getenv( 'METRICS_REDIS_PASSWORD' ) ?: null;

	return $options;
} );
```

PromPress reads these options as soon as it loads, so add the filter in a must-use plugin. A theme or a regular plugin may load too late.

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

## Releasing

1. Set the new version in the `prompress.php` header, the `PROMPRESS_VERSION` constant and `Stable tag` in `README.txt`, and add a changelog entry to `README.txt`.
2. Merge to `main`.
3. Publish a GitHub release tagged with the version, e.g. `1.3.0` or `v1.3.0`. Pre-releases are not deployed.

The `Release to WordPress.org` workflow then checks that the three versions match the tag, builds the plugin with production dependencies, commits it to the WordPress.org SVN trunk and a new SVN tag, and attaches `prompress.zip` to the GitHub release.

Running the workflow manually from the Actions tab does a dry run: it builds and prepares the SVN changes without committing them.

Deploying needs the `SVN_USERNAME` and `SVN_PASSWORD` repository secrets. The password is the SVN password from your WordPress.org profile (Account & Security), not your account password.

## Contributions

Feel free to create issues and pull requests.
