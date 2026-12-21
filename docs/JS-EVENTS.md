# JavaScript API and events

Everything below is for the 4.0 storefront engine unless a section says 3.x. Events are `CustomEvent`s dispatched on `document`: listen with `document.addEventListener( name, handler )`, the payload is in `event.detail`. Updated for 4.1.4: the payloads below are the ones the code sends.

## Public API (supported from 4.1.4)

These are the supported ways to drive a filter from your own script. Other properties and methods of a filter object are internal and may change in any release.

| Call | Returns | What it does |
| --- | --- | --- |
| `WPF4.get( id )` | filter or `null` | The filter with this ID on the page (`12` or `'12'`). A filter shown twice (sidebar and above the products) has two objects that share one state; `get` returns the first. |
| `WPF4.filters` | array | Every filter object on the page. |
| `filter.id`, `filter.root` | string, element | The filter ID, and its root element (`.wpf4[data-filter="ID"]`). |
| `filter.collect()` | object | The current values as canonical params (see below), including values picked but not yet applied when "Update results automatically" is off. |
| `filter.set( params, opts )` | Promise | Sets the values and loads the results (see below). |
| `filter.clearAll()` | Promise | Clears every value and loads the results, like the Clear button. |
| `filter.request( reason )` | Promise | Loads the results for the current values. Resolves with the JSON answer, or `undefined` when the request failed (`wpf:error` tells why). |

Filters start on `DOMContentLoaded`. Wait for `wpf:ready` (or check `WPF4.get( id )`) before calling them.

### Canonical params

An object of `wpf_<key>` names, as in the filtered page address: `{ wpf_color: 'red,blue', wpf_price: '10-50', wpf_q: 'oak', wpf_page: '2' }`. Lists are comma separated slugs; a range is `min-max`, `10-` (from 10) or `-50` (up to 50); a search box holds its text. Only keys the filter has a block for are used.

### `filter.set( params, opts )`

```js
var f = WPF4.get( 12 );
f.set( { color: [ 'red', 'blue' ], price: '10-50' }, { merge: true } ).then( function ( res ) {
	if ( res ) { console.log( res.count + ' products' ); }
} );
```

- `params`: canonical params. The `wpf_` prefix may be left out, an array is joined with commas, and `null`, `undefined`, `false` or `''` removes a value. Without `wpf_page` the results start on page 1, as after a pick in the form.
- `opts.merge` (default `false`): `false` replaces every value (a value not passed is cleared); `true` keeps the values not passed.
- `opts.request` (default `true`): `false` only sets the controls; call `filter.request( 'api' )` later.
- `opts.reason` (default `'api'`): passed to `wpf:change`, `wpf:request` and `wpf:results`.
- `opts.keepHidden` (default `false`): blocks hidden by a condition ("Show this block only after a pick in…", "Hide when fewer than N products", "Hide when it has only one choice") normally lose their picks. `true` keeps them for this request and the conditions check after its results; the next change in the form clears them again.

`set` fires `wpf:change` when a value changed, then requests the results. The Promise resolves with the JSON answer, or `null` when no request was sent or it failed. A filter set to send shoppers to a results page (the Results module) goes to that page, as a pick in the form does.

`filter.applyParams( params )` from earlier versions still works (it sets the controls only: no event, no request); use `set( params, { request: false } )` instead.

### Request reasons

`change` (a pick or a search box), `submit` (Apply or Enter), `chip`, `clear`, `page`, `more` (Show more / infinite scroll), `popstate` (Back / Forward), `remember` ("Use your last filters again"), `conditions` (a hidden block was cleared), `finder`, `api` (default of `set()`), plus any reason your own script passes.

## Events

| Event | When | `detail` |
| --- | --- | --- |
| `wpf:ready` | A filter started (also a filter the builder preview swaps in). | `{ filterId, filter }` - `filter` is the filter object. |
| `wpf:change` | A control changed (checkbox, radio, dropdown, slider, star "Clear", a search box when it is left or Enter is pressed) or `set()` changed a value. Fired before the request; with "Update results automatically" off no request follows until Apply. Typing in a search box requests results (from 3 characters, 600 ms after the last key) without this event. | `{ filterId, control, params }` - `control` is the changed element (`null` from `set()`), `params` the values after the change (`filter.collect()`). From `set()` also `reason`, and `keepHidden: true` when asked. |
| `wpf:request` | A request for new results starts. | `{ filterId, params, reason }` |
| `wpf:results` | New results are in the product list and the counts are refreshed. Re-run your own scripts on the new product cards here. | `{ filterId, count, params, response, reason }` - `count` is the number of matching products, `response` the JSON answer (`count`, `facets`, `params`, `url`, `canonical`, `title`, `page`, `pages`, `per_page`, `html`, `result_count_html`, `pagination_html`, `has_more`, ...; PHP filter `woobewoo_pf_frontend4_response`). `keepHidden: true` for a `set()` request that asked for it. |
| `wpf:error` | The request failed (network, server or firewall error). The previous results stay on the page. | `{ filterId, error, params, reason }` - `error` is an `Error` (`'HTTP 500'` and the like). |
| `wpf:drawer` | The phone drawer opened or closed. | `{ filterId, open }` |
| `wpf:finder` | The step-by-step finder opened or closed. | `{ filterId, open }` |
| `wpf:layout` | The automatic sidebar placement built its row (filter column beside the products). | `{ filterId, row, side, main, mode }` - `mode` is `side`, `stack` or `block`. |
| `wpf:addon-swapped` | A page-builder product grid (Essential Addons, Ultimate Addons, Element Pack...) was replaced with the filtered one. | `{ filterId, selector }` |
| `wpf4:conditions` | The block visibility rules ran. | `{ filterId, filter, visible, hidden, shown, cleared }` - `visible` maps block keys to `true` / `false`; the others list block keys. |
| `wpf:redirect` | Right before a filter with "Send shoppers to another page" leaves for the results page. | `{ filterId, params, url, reason }` |

Requests that a newer request makes stale (a shopper typing on, or picking again before the answer came) fire no `wpf:results` and no `wpf:error`.

`window.wpf4.conditions.evaluate( filter )` (also `WPF4.conditions.evaluate`) re-runs the visibility rules by hand.

The platform modules listen to `wpf:results` (and the 3.x `wpfAjaxSuccess`) to keep the address bar pretty when "Clean links" is on and to refresh the Share button state.

## Example

```js
document.addEventListener( 'wpf:results', function ( e ) {
	console.log( e.detail.count + ' products for filter #' + e.detail.filterId + ' (' + e.detail.reason + ')' );
} );
```

## 3.x compatibility events (classic engine)

| Event | When | `detail` |
| --- | --- | --- |
| `wpfAjaxSuccess` | After a successful AJAX update of the product loop. A plain `Event`. | none |
| `wpf-synchro` (jQuery) | Triggered on inputs of synchronised filters when their state is copied. | - |

## Helpers you can use from JavaScript

- `window.wpfLinksApi.prettyUrl( base, params )` - build a pretty URL in the browser (same rules as `woobewoo_pf_pretty_url()` in PHP).
- `window.wpfLinksApi.canonicalFromSearch( location.search )` - canonical params from a query string (legacy or canonical names).
- `window.wpfLinksApi.currentPretty()` - the pretty URL of the current page state, or `null`.
