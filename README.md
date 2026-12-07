# Kirby QL

Kirby's Query Language API combines the flexibility of Kirby's data structures, the power of GraphQL and the simplicity of REST.

The Kirby QL API takes POST requests with standard JSON objects and returns highly customized results that fit your application.

## Playground

You can play in our [KQL sandbox](https://kql.getkirby.com). The sandbox is based on the Kirby starterkit.

> ℹ️ Source code of the playground is [available on GitHub](https://github.com/getkirby/kql.getkirby.com).

## Example

Given a POST request to: `/api/query`

```json
{
  "query": "page('photography').children",
  "select": {
    "url": true,
    "title": true,
    "text": "page.text.markdown",
    "images": {
      "query": "page.images",
      "select": {
        "url": true
      }
    }
  },
  "pagination": {
    "limit": 10
  }
}
```

<details open>
<summary>🆗 Response</summary>

```json
{
  "code": 200,
  "result": {
    "data": [
      {
        "url": "https://example.com/photography/trees",
        "title": "Trees",
        "text": "Lorem <strong>ipsum</strong> …",
        "images": [
          {
            "url": "https://example.com/media/pages/photography/trees/1353177920-1579007734/cheesy-autumn.jpg"
          },
          {
            "url": "https://example.com/media/pages/photography/trees/1940579124-1579007734/last-tree-standing.jpg"
          },
          {
            "url": "https://example.com/media/pages/photography/trees/3506294441-1579007734/monster-trees-in-the-fog.jpg"
          }
        ]
      },
      {
        "url": "https://example.com/photography/sky",
        "title": "Sky",
        "text": "<h1>Dolor sit amet</h1> …",
        "images": [
          {
            "url": "https://example.com/media/pages/photography/sky/183363500-1579007734/blood-moon.jpg"
          },
          {
            "url": "https://example.com/media/pages/photography/sky/3904851178-1579007734/coconut-milkyway.jpg"
          }
        ]
      }
    ],
    "pagination": {
      "page": 1,
      "pages": 1,
      "offset": 0,
      "limit": 10,
      "total": 2
    }
  },
  "status": "ok"
}
```

</details>

## Installation

KQL 4 requires Kirby 6. For Kirby 5, please use [KQL 3.1](https://github.com/getkirby/kql/releases/tag/3.1.0), which requires Kirby 5.6.4 or newer.

### Manual

[Download](https://github.com/getkirby/kql/releases) and copy this repository to `/site/plugins/kql` of your Kirby installation.

### Composer

```bash
composer require getkirby/kql
```

## Documentation

### API Endpoint

KQL adds a new `query` API endpoint to your Kirby API (i.e. `yoursite.com/api/query`). This endpoint [requires authentication](https://getkirby.com/docs/guide/api/authentication).

Like the REST API, the endpoint respects the [permissions](https://getkirby.com/docs/guide/users/permissions) of the authenticated user. A page, file or user that their role cannot access is `null` in the result, as if it did not exist. Lists like `site.children` or `kirby.users` only hold the pages, files and users that their role can list.

Counts and positions still take the pages, files and users into account that the role cannot list. Methods like `indexOf`, `isLast`, `hasNext` or `hasChildren` look at all siblings or children, and a collection that the site paginates itself, e.g. with `kirby.collection()`, keeps the `total` and `pages` of all its items in its pagination. None of them returns the hidden pages, files or users, or any of their data.

You can switch off authentication in your config at your own risk:

```php
return [
  'kql' => [
    'auth' => false
  ]
];
```

Without authentication, there is no user whose permissions could apply, so anyone can query all pages, files and users that KQL allows, including drafts and unsaved changes. The `kql()` helper in your PHP code also reaches all pages, files and users, but it only returns unsaved changes to logged-in users, unless `kql.auth` is `false`.

### Sending POST Requests

You can use any HTTP request library in your language of choice to make regular POST requests to your `/api/query` endpoint. In this example, we are using [the `fetch` API](https://developer.mozilla.org/en-US/docs/Web/API/Fetch_API) and JavaScript to retrieve data from our Kirby installation.

```js
const api = "https://yoursite.com/api/query";
const username = "apiuser";
const password = "strong-secret-api-password";

const headers = {
  Authorization: "Basic " + Buffer.from(`${username}:${password}`).toString("base64"),
  "Content-Type": "application/json",
  Accept: "application/json",
};

const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "page('notes').children",
    select: {
      title: true,
      text: "page.text.kirbytext",
      slug: true,
      date: "page.date.toDate('d.m.Y')",
    },
  }),
  headers,
});

console.log(await response.json());
```

### `query`

With the query, you can fetch data from anywhere in your Kirby site. You can query fields, pages, files, users, languages, roles and more.

#### Queries Without Selects

When you don't pass the select option, Kirby will try to come up with the most useful result set for you. This is great for simple queries.

##### Fetching the Site Title

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "site.title",
  }),
  headers,
});

console.log(await response.json());
```

<details>
<summary>🆗 Response</summary>

```js
{
  code: 200,
  result: "Kirby Starterkit",
  status: "ok"
}
```

</details>

##### Fetching a List of Page IDs

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "site.children",
  }),
  headers,
});

console.log(await response.json());
```

<details>
<summary>🆗 Response</summary>

```js
{
  code: 200,
  result: [
    "photography",
    "notes",
    "about",
    "error",
    "home"
  ],
  status: "ok"
}
```

</details>

#### Running Field Methods

Queries can even execute field methods.

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "site.title.upper",
  }),
  headers,
});

console.log(await response.json());
```

<details>
<summary>🆗 Response</summary>

```js
{
  code: 200,
  result: "KIRBY STARTERKIT",
  status: "ok"
}
```

</details>

### `select`

KQL becomes really powerful by its flexible way to control the result set with the select option.

#### Select Single Properties and Fields

To include a property or field in your results, list them as an array. Check out our [reference for available properties](https://getkirby.com/docs/reference) for pages, users, files, etc.

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "site.children",
    select: ["title", "url"],
  }),
  headers,
});

console.log(await response.json());
```

<details>
<summary>🆗 Response</summary>

```js
{
  code: 200,
  result: [
    {
      title: "Photography",
      url: "/photography"
    },
    {
      title: "Notes",
      url: "/notes"
    },
    {
      title: "About us",
      url: "/about"
    },
    {
      title: "Error",
      url: "/error"
    },
    {
      title: "Home",
      url: "/"
    }
  ],
  status: "ok"
}
```

</details>

You can also use the object notation and pass true for each key/property you want to include.

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "site.children",
    select: {
      title: true,
      url: true,
    },
  }),
  headers,
});

console.log(await response.json());
```

<details>
<summary>🆗 Response</summary>

```js
{
  code: 200,
  result: [
    {
      title: "Photography",
      url: "/photography"
    },
    {
      title: "Notes",
      url: "/notes"
    },
    {
      title: "About us",
      url: "/about"
    },
    {
      title: "Error",
      url: "/error"
    },
    {
      title: "Home",
      url: "/"
    }
  ],
  status: "ok"
}
```

</details>

#### Using Queries for Properties and Fields

Instead of passing true, you can also pass a string query to specify what you want to return for each key in your select object.

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "site.children",
    select: {
      title: "page.title",
    },
  }),
  headers,
});

console.log(await response.json());
```

<details>
<summary>🆗 Response</summary>

```js
{
  code: 200,
  result: [
    {
      title: "Photography",
    },
    {
      title: "Notes",
    },
    ...
  ],
  status: "ok"
}
```

</details>

#### Executing Field Methods

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "site.children",
    select: {
      title: "page.title.upper",
    },
  }),
  headers,
});

console.log(await response.json());
```

<details>
<summary>🆗 Response</summary>

```js
{
  code: 200,
  result: [
    {
      title: "PHOTOGRAPHY",
    },
    {
      title: "NOTES",
    },
    ...
  ],
  status: "ok"
}
```

</details>

#### Creating Aliases

String queries are a perfect way to create aliases or return variations of the same field or property multiple times.

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "page('notes').children",
    select: {
      title: "page.title",
      upperCaseTitle: "page.title.upper",
      lowerCaseTitle: "page.title.lower",
      guid: "page.id",
      date: "page.date.toDate('d.m.Y')",
      timestamp: "page.date.toTimestamp",
    },
  }),
  headers,
});

console.log(await response.json());
```

<details>
<summary>🆗 Response</summary>

```js
{
  code: 200,
  result: [
    {
      title: "Explore the universe",
      upperCaseTitle: "EXPLORE THE UNIVERSE",
      lowerCaseTitle: "explore the universe",
      guid: "notes/explore-the-universe",
      date: "21.04.2018",
      timestamp: 1524316200
    },
    { ... },
    { ... },
    ...
  ],
  status: "ok"
}
```

</details>

#### Subqueries

With such string queries you can of course also include nested data

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "page('photography').children",
    select: {
      title: "page.title",
      images: "page.images",
    },
  }),
  headers,
});

console.log(await response.json());
```

<details>
<summary>🆗 Response</summary>

```js
{
  code: 200,
  result: [
    {
      title: "Trees",
      images: [
        "photography/trees/cheesy-autumn.jpg",
        "photography/trees/last-tree-standing.jpg",
        "photography/trees/monster-trees-in-the-fog.jpg",
        "photography/trees/sharewood-forest.jpg",
        "photography/trees/stay-in-the-car.jpg"
      ]
    },
    { ... },
    { ... },
    ...
  ],
  status: "ok"
}
```

</details>

#### Subqueries With Selects

You can also pass an object with a `query` and a `select` option

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "page('photography').children",
    select: {
      title: "page.title",
      images: {
        query: "page.images",
        select: {
          filename: true,
        },
      },
    },
  }),
  headers,
});

console.log(await response.json());
```

<details>
<summary>🆗 Response</summary>

```js
{
  code: 200,
  result: [
    {
      title: "Trees",
      images: [
        {
          filename: "cheesy-autumn.jpg"
        },
        {
          filename: "last-tree-standing.jpg"
        },
        {
          filename: "monster-trees-in-the-fog.jpg"
        },
        {
          filename: "sharewood-forest.jpg"
        },
        {
          filename: "stay-in-the-car.jpg"
        }
      ]
    },
    { ... },
    { ... },
    ...
  ],
  status: "ok"
}
```

</details>

### Pagination

Whenever you query a collection (pages, files, users, roles, languages), you can paginate through its entries with the `pagination` option. The result then holds the entries in `data` and the pagination details in `pagination`. Without a `select`, `data` holds the entries as the collection renders them, e.g. the ids of pages. Without the option, the result is the plain list of all entries. The exception is a collection that your site already paginates, such as a `latest` collection defined with `$site->children()->paginate(10)`: it always comes with `data` and `pagination`, and `collection("latest").pagination.pages` reads its pagination in a query.

#### `limit`

The `limit` option sets the number of entries per page. If you only pass a `page`, each page has 20 entries.

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "page('notes').children",
    pagination: {
      limit: 5,
    },
    select: {
      title: "page.title",
    },
  }),
  headers,
});

console.log(await response.json());
```

<details>
<summary>🆗 Response</summary>

```js
{
  code: 200,
  result: {
    data: [
      {
        title: "Across the ocean"
      },
      {
        title: "A night in the forest"
      },
      {
        title: "In the jungle of Sumatra"
      },
      {
        title: "Through the desert"
      },
      {
        title: "Himalaya and back"
      }
    ],
    pagination: {
      page: 1,
      pages: 2,
      offset: 0,
      limit: 5,
      total: 7
    }
  },
  status: "ok"
}
```

</details>

#### `page`

You can jump to any page in the resultset with the `page` option.

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "page('notes').children",
    pagination: {
      page: 2,
      limit: 5,
    },
    select: {
      title: "page.title",
    },
  }),
  headers,
});

console.log(await response.json());
```

<details>
<summary>🆗 Response</summary>

```js
{
  code: 200,
  result: {
    data: [
      {
        title: "Chasing waterfalls"
      },
      {
        title: "Exploring the universe"
      }
    ],
    pagination: {
      page: 2,
      pages: 2,
      offset: 5,
      limit: 5,
      total: 7
    }
  },
  status: "ok"
}
```

</details>

### Pagination in Subqueries

Pagination settings also work for subqueries. Each paginated subquery returns its own `data` and `pagination`.

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "page('photography').children",
    select: {
      title: "page.title",
      images: {
        query: "page.images",
        pagination: {
          limit: 5,
        },
        select: {
          filename: true,
        },
      },
    },
  }),
  headers,
});

console.log(await response.json());
```

### Multiple Queries in a Single Call

With the power of selects and subqueries you can basically query the entire site in a single request

```js
const response = await fetch(api, {
  method: "post",
  body: JSON.stringify({
    query: "site",
    select: {
      title: "site.title",
      url: "site.url",
      notes: {
        query: "page('notes').children.listed",
        select: {
          title: true,
          url: true,
          date: "page.date.toDate('d.m.Y')",
          text: "page.text.kirbytext",
        },
      },
      photography: {
        query: "page('photography').children.listed",
        select: {
          title: true,
          images: {
            query: "page.images",
            select: {
              url: true,
              alt: true,
              caption: "file.caption.kirbytext",
            },
          },
        },
      },
      about: {
        query: "page('about')",
        select: {
          text: "page.text.kirbytext",
        },
      },
    },
  }),
  headers,
});

console.log(await response.json());
```

### Allowing Methods

KQL is very strict with allowed methods by default. Custom page methods, file methods or model methods are not allowed to make sure you don't miss an important security issue by accident. You can allow additional methods though.

Field methods work differently: queries can call all core and custom field methods, including those from plugins. KQL refuses the core field methods that would run code or render values from the query, but it cannot know what a field method from a plugin does. If one renders content, creates thumbs or fetches URLs, block it with `kql.methods.blocked`, e.g. with `Kirby\Content\Field::myMethod` (see [Blocking Methods](#blocking-methods)).

The same goes for global functions such as `page("about")`, `users` or `t("save")`: queries can call all of them, including those that plugins add to `Kirby\Query\Query::$entries`. KQL cannot know what a function from a plugin does. If one returns data that your API should not expose, block it with `kql.methods.blocked`, e.g. with `Kirby\Query\Query::myFunction` (see [Blocking Methods](#blocking-methods)).

#### Allow List

The most straight forward way is to define allowed methods in your config.

```php
return [
  'kql' => [
    'methods' => [
      'allowed' => [
        'MyCustomPage::cover'
      ]
    ]
  ]
];
```

The entry also covers subclasses.

#### DocBlock Comment

You can also add a comment to your methods' doc blocks to allow them:

```php
class MyCustomPage extends Page
{
  /**
   * @kql-allowed
   */
  public function cover()
  {
    return $this->images()->findBy('name', 'cover') ?? $this->image();
  }
}
```

This works for model methods as well as for custom page methods, file methods or other methods defined in plugins.

```php
Kirby::plugin('your-name/your-plugin', [
  'pageMethods' => [
    /**
     * @kql-allowed
     */
    'cover' => function () {
      return $this->images()->findBy('name', 'cover') ?? $this->image();
    }
  ]
]);
```

### Blocking Methods

You can block individual class methods that would normally be accessible by listing them in your config:

```php
return [
  'kql' => [
    'methods' => [
      'blocked' => [
        'Kirby\Cms\Page::url'
      ]
    ]
  ]
];
```

The entry also covers subclasses, so `Kirby\Cms\Page::url` is blocked for your page models as well. Core and custom field methods can be blocked the same way, e.g. with `Kirby\Content\Field::toPages`. Blocking a core field method also blocks its aliases, such as `kt` for `kirbytext`.

Global functions are blocked with `Kirby\Query\Query` and their name, e.g. `Kirby\Query\Query::t` for `t("save")`. The functions that stand for a method of the app, such as `page("about")` or `users`, also follow the entries for `Kirby\Cms\App`, e.g. `Kirby\Cms\App::users`.

### Blocking Classes

Sometimes you might want to reduce access to various parts of the system. This can be done by blocking individual methods (see above) or by blocking entire classes.

```php
return [
  'kql' => [
    'classes' => [
      'blocked' => [
        'Kirby\Cms\User'
      ]
    ]
  ]
];
```

Now, access to any user is blocked, including users with a custom user model.

### Custom Classes and Interceptors

If you want to add support for a custom class or a class in Kirby's source that is not supported yet, you can list your own interceptors in your config

```php
return [
  'kql' => [
    'interceptors' => [
      'Kirby\Cms\System' => 'SystemInterceptor'
    ],
    'methods' => [
      'allowed' => [
        'Kirby\Cms\App::system'
      ]
    ]
  ]
];
```

The examples in this section and the next one reach the system with `kirby.system`. Queries cannot call `$kirby->system()` by default, so the config also allows `Kirby\Cms\App::system`.

An interceptor also applies to subclasses of its class, so an interceptor for `Kirby\Cms\Page` covers your page models. If several classes in the inheritance chain have an interceptor, the one for the nearest class wins.

You can put the class for such a custom interceptor in a plugin for example.

```php
class SystemInterceptor extends Kirby\Kql\Interceptor
{
  public const CLASS_ALIAS = 'system';

  protected $toArray = [
    'isInstallable',
  ];

  public function allowedMethods(): array
  {
    return [
      'isInstallable',
    ];
  }
}
```

Interceptor classes are pretty straight forward. With the `CLASS_ALIAS` you can give objects with that class a short name for KQL queries. The `$toArray` property lists all methods that should be rendered if you don't run a subquery. I.e. in this case `kirby.system` would render an array with the `isInstallable` value.

The `allowedMethods` method must return an array of all methods that can be access for this object. In addition to that you can also create your own custom methods in an interceptor that will then become available in KQL.

```php
class SystemInterceptor extends Kirby\Kql\Interceptor
{
  ...

  public function allowedMethods(): array
  {
    return [
      'isInstallable',
      'isReady',
    ];
  }

  protected function isReady()
  {
    return 'yes it is!';
  }
}
```

This custom method can now be used with `kirby.system.isReady` in KQL and will return `yes it is!`. A query only reaches the methods listed in `allowedMethods()`, whether they are public or protected, and `Kirby\Cms\System::isReady` in `kql.methods.blocked` can still block it. Keep such methods protected, so that PHP code calling the interceptor cannot skip these lists either.

### Unintercepted Classes

If you want to fully allow access to an entire class without putting an interceptor in between, you can add the class to the allow list in your config:

```php
return [
  'kql' => [
    'classes' => [
      'allowed' => [
        'Kirby\Cms\System'
      ]
    ],
    'methods' => [
      'allowed' => [
        'Kirby\Cms\App::system'
      ]
    ]
  ]
];
```

Queries such as `kirby.system.isLocal` then call the method of the system object directly. This will introduce full access to all public class methods, for the class and its subclasses, unless an interceptor applies. This can be very risky though and you should avoid this if possible.

### Values From the Query

KQL renders and parses the values from your content, e.g. with `page.text.kirbytext` or `page.text.toBlocks.toHtml`. It does not do this with values that a query supplies itself, e.g. with `or("…")`, `value("…")` or the arguments of other field methods. The field methods `excerpt`, `kirbytags`, `kirbytext`, `kirbytextinline`, `markdown`, `permalinksToUrls`, `toBlocks`, `toEntries`, `toLayouts`, `toLink`, `toObject` and `toStructure`, and their aliases such as `kt`, refuse such values, even if you allow them in your config.

### Thumbs

Every thumb size writes a thumb job that its URL then renders. Queries can therefore only create thumbs from the presets in the `thumbs.presets` and `thumbs.srcsets` options of your config, e.g. with `file.thumb("card")` or `file.srcset("default")`. `resize`, `crop`, `blur` with a number of pixels, and `thumb` and `srcset` with options of their own are refused.

If everyone who can send queries is trusted, you can allow any thumb in your config:

```php
return [
  'kql' => [
    'thumbs' => true
  ]
];
```

### No Mutations

KQL only offers access to data in your site. It does not support any mutations. All destructive methods are blocked and cannot be accessed in queries.

## Plugins

- [KQL + 11ty](https://github.com/getkirby/eleventykit)
- [KQL + Nuxt](https://github.com/johannschopplich/cacao-kit-frontend)

## What's Kirby?
- **[getkirby.com](https://getkirby.com)** – Get to know the CMS.
- **[Try it](https://getkirby.com/try)** – Take a test ride with our online demo. Or download one of our kits to get started.
- **[Documentation](https://getkirby.com/docs/guide)** – Read the official guide, reference and cookbook recipes.
- **[Issues](https://github.com/getkirby/kirby/issues)** – Report bugs and other problems.
- **[Feedback](https://feedback.getkirby.com)** – You have an idea for Kirby? Share it.
- **[Forum](https://forum.getkirby.com)** – Whenever you get stuck, don't hesitate to reach out for questions and support.
- **[Discord](https://chat.getkirby.com)** – Hang out and meet the community.
- **[Mastodon](https://mastodon.social/@getkirby)** – Spread the word.
- **[Bluesky](https://bsky.app/profile/getkirby.com)** – Spread the word.

---

## License

[MIT](./LICENSE.md) License © 2020 [Bastian Allgeier](https://getkirby.com)
