# HTML Placeholder Rendering System

A high-performance HTML placeholder rendering system in PHP that delivers HTML immediately and resolves placeholders asynchronously.

## Architecture

### Two-Phase Approach

1. **Phase 1 (Immediate)**: HTML skeleton with placeholders is sent to the client immediately (minimal TTFB)
2. **Phase 2 (Async)**: JavaScript fetches resolved placeholders from API, which batches and resolves them in parallel

### Data Flow

```
Client Request → index.php → HTML Template (with {{placeholders}})
                                    ↓
                            Immediate Response (TTFB ~0ms)
                                    ↓
                            JavaScript fetches /api.php?ids=...
                                    ↓
                            API batches requests, resolves dependencies
                                    ↓
                            Returns resolved values → JS injects into DOM
```

### Core Components

- **index.php**: Main entry point that serves HTML template immediately
- **api.php**: Batch placeholder resolver endpoint
- **PlaceholderResolver.php**: Core resolver with dependency graph, DFS traversal, memoization, and cycle detection
- **DataProvider.php**: Simulates DB/API data sources with configurable delays
- **config.php**: Configuration (delays, nesting depth, cache settings)
- **template.html**: HTML template with test placeholders
- **app.js**: Frontend JavaScript for async placeholder injection

## Key Features

✅ **Immediate HTML skeleton** - No blocking, minimal TTFB  
✅ **Batched placeholder resolution** - Single API call for all placeholders  
✅ **Nested placeholder support** - Resolves dependencies recursively  
✅ **Cycle detection** - Prevents infinite loops  
✅ **O(n) complexity** - Linear time complexity  
✅ **Configurable max nesting depth** - Prevents stack overflow  
✅ **Caching** - Redis with in-memory fallback  
✅ **Parallel API calls** - Uses curl_multi for concurrent requests  
✅ **Single-pass replacement** - Efficient final replacement  
✅ **Configurable delays** - Per-placeholder delay configuration  
✅ **Docker single-command startup** - Easy deployment  

## File Structure

```
/
├── index.php                 # Main entry point
├── api.php                   # Batch placeholder API endpoint
├── PlaceholderResolver.php   # Core resolver with DFS + cycle detection
├── DataProvider.php          # Simulates DB/API with configurable delays
├── config.php                # Configuration (delays, nesting depth, cache)
├── template.html             # HTML template with {{placeholders}}
├── app.js                    # Frontend JS for async injection
├── Dockerfile                # PHP container
├── docker-compose.yml        # Docker Compose setup
└── README.md                 # This file
```

## Placeholder Resolution Algorithm

1. **Extract all placeholder IDs** from requested set
2. **Build dependency graph** by parsing placeholder values for nested `{{id}}`
3. **DFS traversal with memoization** to resolve dependencies
4. **Cycle detection**: Track visited nodes in current path
5. **Batch API calls**: Group placeholders by data source, use parallel execution
6. **Cache results**: Store resolved values with TTL
7. **Single-pass replacement**: Replace all placeholders in one iteration

### Complexity Analysis

- **Dependency graph construction**: O(n) where n = number of placeholders
- **DFS traversal**: O(n + e) where e = edges (dependencies)
- **Final replacement**: O(n) single pass
- **Overall**: O(n) linear complexity

### Cycle Detection

- Tracks `visited` set (all processed nodes)
- Tracks `path` set (current DFS path)
- If node in path → cycle detected
- Handles by returning `[CYCLE:id]` marker

## Test Data

The system includes test placeholders:

- **Fast (≤100ms)**: `fast_1` through `fast_5`
- **Medium (~500ms)**: `medium_1` through `medium_5`
- **Slow (2-3s)**: `slow_1` through `slow_5`
- **Nested**: `hero_title` → "Welcome {{user_name}}", `greeting` → "{{fast_1}} {{medium_1}}"
- **Cyclic**: `cycle_a` → "A depends on {{cycle_b}}", `cycle_b` → "B depends on {{cycle_a}}"

## Running the Demo

### Prerequisites

- Docker and Docker Compose installed

### Startup

1. Start the application:
   ```bash
   docker-compose up
   ```

2. Open your browser:
   ```
   http://localhost:8080
   ```

### What to Observe

1. **Immediate HTML skeleton**: Page loads instantly with placeholders visible as `{{placeholder_id}}`
2. **Progressive resolution**: Placeholders are filled in progressively:
   - Fast placeholders appear first (~50-100ms)
   - Medium placeholders appear next (~500ms)
   - Slow placeholders appear last (2-3 seconds)
3. **Performance stats**: Check the statistics section for:
   - TTFB (Time To First Byte)
   - Number of resolved placeholders
   - Total resolution time
4. **Activity log**: Monitor the console log for resolution progress
5. **Cycle detection**: Cyclic placeholders show `[CYCLE:id]` markers

### Expected Behavior

- **TTFB**: < 10ms (HTML skeleton sent immediately)
- **Placeholder resolution**: Parallel execution (max delay = slowest placeholder)
- **Visual feedback**: Placeholders show loading state, then resolved state
- **Error handling**: Invalid or cyclic placeholders are marked appropriately

## Configuration

Edit `config.php` to customize:

- **Placeholder definitions**: Add/modify placeholders with delays and values
- **Cache TTL**: Default 60 seconds
- **Max nesting depth**: Default 10 levels
- **Redis connection**: Configure host/port or use in-memory fallback

### Adding New Placeholders

```php
'my_placeholder' => [
    'delay_ms' => 200,
    'value' => 'My Value with {{nested_placeholder}}',
    'source' => 'api', // or 'db'
],
```

## Performance Characteristics

- **TTFB**: < 10ms (immediate HTML skeleton)
- **Placeholder resolution**: Parallel execution (max delay = slowest placeholder)
- **Complexity**: O(n) linear
- **Caching**: Reduces redundant lookups
- **Batch processing**: Single API call for all placeholders

## Architecture Decisions

### Why Two-Phase Approach?

- **Minimal TTFB**: Client receives HTML immediately
- **Progressive enhancement**: Placeholders filled asynchronously
- **Better UX**: Users see content structure immediately
- **Scalability**: Backend can handle resolution independently

### Why DFS with Memoization?

- **Efficiency**: Each placeholder resolved only once
- **Dependency handling**: Resolves dependencies before dependents
- **Cycle safety**: Detects and handles cycles gracefully

### Why Batch API Calls?

- **Reduced overhead**: Single HTTP request instead of N requests
- **Parallel execution**: All placeholders fetched concurrently
- **Network efficiency**: Minimizes round trips

## Troubleshooting

### Redis Connection Issues

If Redis is unavailable, the system automatically falls back to in-memory caching. Check logs for:
```
[PlaceholderResolver] Redis connection failed, using in-memory cache
```

### Placeholder Not Resolving

- Check `config.php` for placeholder definition
- Verify placeholder ID matches exactly (case-sensitive)
- Check activity log for error messages

### Slow Performance

- Verify delays are configured correctly
- Check if Redis is running for caching
- Monitor API endpoint response times

## License

This is a demonstration project for educational purposes.

