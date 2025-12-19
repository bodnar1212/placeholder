# Handling Slow Placeholders

## Problem

When placeholders have long delays (2-3 seconds), they block the entire API response, causing:
- Poor user experience (users wait for slow data)
- High perceived latency
- Blocked rendering of fast content

## Solution: Progressive Loading

The system now supports **progressive loading** that:
1. Returns fast placeholders immediately (< 500ms)
2. Fetches slow placeholders separately in the background
3. Updates the UI progressively as data arrives

## How It Works

### API Endpoints

#### Standard Mode (Default)
```
GET /api.php?ids=fast_1,medium_1,slow_1
```
- Waits for ALL placeholders to resolve
- Returns complete response when done
- Use for: Small sets, all placeholders needed together

#### Progressive Mode
```
GET /api.php?ids=fast_1,medium_1,slow_1&progressive=1&timeout=500
```
- Returns fast/medium placeholders within timeout (500ms)
- Returns `pending` array with slow placeholder IDs
- Client fetches slow ones separately
- Use for: Large sets, better UX with slow data sources

### Response Format

#### Standard Response
```json
{
  "fast_1": "Fast Value 1",
  "medium_1": "Medium Value 1",
  "slow_1": "Slow Value 1"
}
```

#### Progressive Response
```json
{
  "resolved": {
    "fast_1": "Fast Value 1",
    "medium_1": "Medium Value 1"
  },
  "pending": ["slow_1", "slow_2"],
  "duration_ms": 485
}
```

## Frontend Implementation

The frontend automatically:
1. Makes first request with `progressive=1&timeout=500`
2. Updates fast placeholders immediately
3. Makes second request for pending (slow) placeholders
4. Updates slow placeholders when they arrive

### Configuration

In `app.js`, you can control progressive mode:

```javascript
// Enable progressive mode (default)
fetchPlaceholders(placeholderIds, true);

// Disable progressive mode (waits for all)
fetchPlaceholders(placeholderIds, false);
```

## Placeholder Categorization

Placeholders are automatically categorized by delay:

- **Fast**: ≤ 200ms
- **Medium**: 200-1000ms  
- **Slow**: > 1000ms

Slow placeholders are always deferred to a second request.

## Performance Benefits

### Before (Standard Mode)
- Request with fast + slow placeholders: **~3000ms** (waits for slowest)
- User sees nothing until all complete

### After (Progressive Mode)
- First request (fast/medium): **~500ms**
- User sees fast content immediately
- Second request (slow): **~2500ms** (in background)
- Total time similar, but perceived performance much better

## Configuration

In `config.php`:

```php
'resolution' => [
    'progressive_mode' => true,        // Enable progressive loading
    'progressive_timeout_ms' => 500,   // Timeout for fast batch
],
```

## API Parameters

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `ids` | string | required | Comma-separated placeholder IDs |
| `progressive` | 0/1 | 0 | Enable progressive mode |
| `timeout` | int | 500 | Timeout in milliseconds for first batch |

## Examples

### Example 1: Progressive Loading
```bash
# First request - returns fast ones
curl "http://localhost:8080/api.php?ids=fast_1,slow_1&progressive=1&timeout=500"

# Response:
{
  "resolved": {"fast_1": "Fast Value 1"},
  "pending": ["slow_1"],
  "duration_ms": 52
}

# Second request - get slow ones
curl "http://localhost:8080/api.php?ids=slow_1"
```

### Example 2: Standard Mode
```bash
# Waits for all
curl "http://localhost:8080/api.php?ids=fast_1,slow_1"

# Response (after ~2000ms):
{
  "fast_1": "Fast Value 1",
  "slow_1": "Slow Value 1"
}
```

## Best Practices

1. **Use progressive mode** when you have mixed fast/slow placeholders
2. **Set appropriate timeout** based on your fast placeholder delays
3. **Show loading indicators** for pending placeholders
4. **Cache slow placeholders** to avoid repeated slow requests
5. **Consider pagination** for very large placeholder sets

## Monitoring

Check logs to see progressive resolution:
```
[API] Resolving 19 placeholders: fast_1, medium_1, slow_1 (progressive: yes, timeout: 500ms)
[API] Progressive resolution: 14 resolved, 5 pending in 485ms
[API] Resolving 5 placeholders: slow_1, slow_2, ... (progressive: no, timeout: none)
[API] Resolved 5 placeholders in 2800ms
```

