# WPGraphQl Yoast SEO Plugin

[![Latest Stable Version](https://poser.pugx.org/ashhitch/wp-graphql-yoast-seo/v/stable)](https://packagist.org/packages/ashhitch/wp-graphql-yoast-seo)
[![Total Downloads](https://poser.pugx.org/ashhitch/wp-graphql-yoast-seo/downloads)](https://packagist.org/packages/ashhitch/wp-graphql-yoast-seo)
[![Monthly Downloads](https://poser.pugx.org/ashhitch/wp-graphql-yoast-seo/d/monthly)](https://packagist.org/packages/ashhitch/wp-graphql-yoast-seo)

![WPGraphQl Yoast SEO Plugin](./banner.png)

## Please note version 4 of the Yoast Plugin is a major update.

If you are stuck on version of Yoast before V4 then use v3 of this plugin.

This is an extension to the WPGraphQL plugin (https://github.com/wp-graphql/wp-graphql) that returns Yoast SEO data.

> Using this plugin? I would love to see what you make with it. 😃 [@ash_hitchcock](https://twitter.com/ash_hitchcock)

**Currently returning SEO data for:**

-   Pages
-   Posts
-   Custom post types
-   Products (WooCommerce)
-   Categories
-   Custom taxonomies
-   WooCommerce Products
-   Yoast Configuration
    -   Webmaster verification
    -   Social profiles
    -   Schemas
    -   Breadcrumbs

> If there is any Yoast data that is not currently returned, please raise an issue so we can add it to the roadmap.

## Quick Install

-   Install from the [WordPress Plugin Directory](https://wordpress.org/plugins/add-wpgraphql-seo/)
-   Clone or download the zip of this repository into your WordPress plugin directory & activate the **WP GraphQL Yoast SEO** plugin
-   Install & activate [WPGraphQL](https://www.wpgraphql.com/)

## Composer

```
composer require ashhitch/wp-graphql-yoast-seo
```

> **Breaking change in v6.0.0 for Composer installs:** the plugin now installs into the `add-wpgraphql-seo/` directory instead of `wp-graphql-yoast-seo/`, to match the wordpress.org plugin slug (see [#204](https://github.com/ashhitch/wp-graphql-yoast-seo/pull/204)). After upgrading, remove the old `wp-graphql-yoast-seo/` directory from `wp-content/plugins/` and update any code or deployment scripts that reference the old path.

## Contributor Setup

This plugin uses Docker for local development to ensure a consistent environment for all contributors.

### Prerequisites

Before you begin, make sure you have installed:

1. [Docker](https://www.docker.com/get-started)
2. [Docker Compose](https://docs.docker.com/compose/install/) (usually included with Docker Desktop)
3. Git

### Getting Started

1. **Clone the repository**:

    ```sh
    git clone https://github.com/ashhitch/wp-graphql-yoast-seo.git
    cd wp-graphql-yoast-seo
    ```

2. **Start the Docker environment**:

    ```sh
    docker-compose up -d
    ```

    This will build and start the following containers:

    - WordPress (accessible at http://localhost:8000)
    - MySQL database
    - phpMyAdmin (accessible at http://localhost:8081)

3. **Access WordPress**:

    The setup script will automatically:

    - Install WordPress
    - Install and activate the WPGraphQL plugin
    - Install and activate the Yoast SEO plugin
    - Activate the wp-graphql-yoast-seo plugin
    - Create some test content (posts and pages)

    Default credentials:

    - Admin Username: `admin`
    - Admin Password: `password`
    - Admin Email: `admin@example.com`

### Development Workflow

1. **Make your code changes** to the plugin files in your local repository.

2. **Test your changes**:
    - Run the automated test suite (see [Running the tests](#running-the-tests))
    - Visit http://localhost:8000 to access the WordPress admin
    - You can use tools like [GraphiQL](https://github.com/wp-graphql/wp-graphql) (included with WPGraphQL) to test your GraphQL queries
3. **Restart containers if needed**:

    ```sh
    docker-compose restart
    ```

4. **View logs**:

    ```sh
    docker-compose logs -f wordpress
    ```

5. **Stop the environment** when you're done:

    ```sh
    docker-compose down
    ```

    To completely remove volumes (database data) as well:

    ```sh
    docker-compose down -v
    ```

### Coding Standards

This plugin follows WordPress Coding Standards. Before submitting a pull request:

1. **Install development dependencies**:

    ```sh
    composer install
    ```

2. **Run code quality checks**:

    ```sh
    composer run phpcs
    ```

3. **Fix coding standards automatically** (when possible):

    ```sh
    composer run phpcbf
    ```

    `phpcbf` exits with code 1 when it has fixed files, so Composer reports the script as failed; that is expected. Pass a path to check or fix a single file, e.g. `composer run phpcs -- includes/resolvers/taxonomy.php`.

### Running the tests

The PHPUnit integration suite runs real GraphQL queries against WordPress with WPGraphQL and Yoast SEO loaded. It uses [`@wordpress/env`](https://www.npmjs.com/package/@wordpress/env) (Docker), separate from the `docker-compose` stack above. WordPress, WPGraphQL and Yoast versions are pinned in `.wp-env.json`.

```sh
composer install
pnpm install
pnpm test:env:start   # first run downloads WordPress and the plugins
pnpm test             # run the whole suite
pnpm test -- --filter TermSeoTest   # run one test class
pnpm test:env:stop
```

Tests live in `tests/` and extend `WP_GQL_SEO_TestCase` (`tests/TestCase.php`), which provides `graphql_query()` and helpers to create posts and terms with Yoast meta. CI runs the suite on every push and pull request to `master`.

`tests/SchemaSnapshotTest.php` compares the plugin's GraphQL schema (every `SEO*` type plus the `seo` / `isPrimary` fields it adds to other types, without descriptions) against `tests/snapshots/seo-schema.txt`, so renaming, removing or retyping a field fails the suite. After an intentional schema change, or after bumping the versions in `.wp-env.json`, regenerate the snapshot and commit it alongside the change:

```sh
pnpm test:update-snapshots
```

The snapshot doesn't cover fields added to core types under names other than `seo` / `isPrimary`, or WooCommerce-only fields (`Product.seo`).

### GraphQL Testing

To test your GraphQL queries with the WPGraphQL Yoast SEO plugin:

1. Access the GraphiQL interface at http://localhost:8000/wp-admin/admin.php?page=graphiql-ide
2. Try some of the example queries from the Usage section below

### Troubleshooting

If you encounter issues:

1. **Check container status**:

    ```sh
    docker-compose ps
    ```

2. **Rebuild containers**:

    ```sh
    docker-compose down
    docker-compose build --no-cache
    docker-compose up -d
    ```

3. **Check WordPress logs**:

    ```sh
    docker-compose logs wordpress
    ```

## Find this useful?

<a href="https://www.buymeacoffee.com/ashhitch" target="_blank"><img src="https://www.buymeacoffee.com/assets/img/custom_images/orange_img.png" alt="Buy Me A Coffee" style="height: 40px !important;width: auto !important;" ></a>

## Canonicals

> Please note canonicals will not be returned if you have the discourage search engines option turned on in your WordPress settings.

## V4 breaking change

Plugin now requires at least Yoast 14.0.0

## V3 breaking change

Image urls are now returned as `mediaItem` type.

This applies to `twitterImage` and `opengraphImage`

## Usage with Gatsby

Checkout the companion [Gatsby plugin](https://github.com/ashhitch/gatsby-plugin-wpgraphql-seo) to add in Metadata and JSON LD schema with ease.

## Usage

To query for the Yoast Data simply add the seo object to your query:

### Post Type Data

```graphql
query GetPages {
    pages(first: 10) {
        edges {
            node {
                id
                title
                seo {
                    canonical
                    title
                    metaDesc
                    focuskw
                    metaRobotsNoindex
                    metaRobotsNofollow
                    opengraphAuthor
                    opengraphDescription
                    opengraphTitle
                    opengraphDescription
                    opengraphImage {
                        altText
                        sourceUrl
                        srcSet
                    }
                    opengraphUrl
                    opengraphSiteName
                    opengraphPublishedTime
                    opengraphModifiedTime
                    twitterTitle
                    twitterDescription
                    twitterImage {
                        altText
                        sourceUrl
                        srcSet
                    }
                    breadcrumbs {
                        url
                        text
                    }
                    cornerstone
                    schema {
                        pageType
                        articleType
                        raw
                    }
                    readingTime
                    fullHead
                }
                author {
                    node {
                        seo {
                            metaDesc
                            metaRobotsNofollow
                            metaRobotsNoindex
                            title
                            social {
                                youTube
                                wikipedia
                                twitter
                                soundCloud
                                pinterest
                                mySpace
                                linkedIn
                                instagram
                                facebook
                            }
                        }
                    }
                }
            }
        }
    }
}
```

### Post Taxonomy Data

```graphql
query GetCategories {
    categories(first: 10) {
        edges {
            node {
                id
                seo {
                    fullHead
                    canonical
                    title
                    metaDesc
                    focuskw
                    metaRobotsNoindex
                    metaRobotsNofollow
                    opengraphAuthor
                    opengraphDescription
                    opengraphTitle
                    opengraphDescription
                    opengraphImage {
                        altText
                        sourceUrl
                        srcSet
                    }
                    twitterTitle
                    twitterDescription
                    twitterImage {
                        altText
                        sourceUrl
                        srcSet
                    }
                    breadcrumbs {
                        url
                        text
                    }
                }
                name
            }
        }
    }
}
```

### User Data

```graphql
query GetUsers {
    users {
        nodes {
            seo {
                metaDesc
                metaRobotsNofollow
                metaRobotsNoindex
                title
                fullHead
                social {
                    youTube
                    wikipedia
                    twitter
                    soundCloud
                    pinterest
                    mySpace
                    linkedIn
                    instagram
                    facebook
                }
            }
        }
    }
}
```

### Edge and Page Info Data

```graphql
query GetPostsWithIsPrimary {
    posts {
        pageInfo {
            startCursor
            seo {
                schema {
                    raw
                }
            }
        }
        nodes {
            title
            slug
            categories {
                edges {
                    isPrimary
                    node {
                        name
                        count
                    }
                }
            }
        }
    }
}
```

### Yoast Config Data

```graphql
query GetSeoConfig {
    seo {
        meta {
            author {
                description
                title
            }
            date {
                description
                title
            }
            config {
                separator
            }
            homepage {
                description
                title
            }
            notFound {
                breadcrumb
                title
            }
        }
        webmaster {
            googleVerify
            yandexVerify
            msVerify
            baiduVerify
        }
        schema {
            siteName
            wordpressSiteName
            siteUrl
            inLanguage
            companyName
            companyOrPerson
            companyLogo {
                mediaItemUrl
            }
            logo {
                mediaItemUrl
            }
            personLogo {
                mediaItemUrl
            }
        }
        breadcrumbs {
            showBlogPage
            separator
            searchPrefix
            prefix
            homeText
            enabled
            boldLast
            archivePrefix
            notFoundText
        }
        social {
            facebook {
                url
                defaultImage {
                    mediaItemUrl
                }
            }
            instagram {
                url
            }
            linkedIn {
                url
            }
            mySpace {
                url
            }
            pinterest {
                url
                metaTag
            }
            twitter {
                cardType
                username
            }
            wikipedia {
                url
            }
            youTube {
                url
            }
            otherSocials
        }
        openGraph {
            frontPage {
                title
                description
                image {
                    altText
                    sourceUrl
                    mediaItemUrl
                }
            }
            defaultImage {
                altText
                sourceUrl
                mediaItemUrl
            }
        }
        contentTypes {
            post {
                title
                schemaType
                metaRobotsNoindex
                metaDesc
                schema {
                    raw
                }

                archive {
                    fullHead
                    archiveLink
                    breadcrumbTitle
                    hasArchive
                    metaDesc
                    metaRobotsNoindex
                    title
                }
            }
            page {
                metaDesc
                metaRobotsNoindex
                schemaType
                title
                schema {
                    raw
                }
            }
        }
        redirects {
            origin
            target
            format
            type
        }
    }
}
```

### Site Identity and Publishing Policies

```graphql
query GetSiteIdentity {
    seo {
        schema {
            enabled
            siteName
            alternateSiteName
            companyName
            companyAlternateName
            policies {
                publishingPrinciples {
                    uri
                    ... on NodeWithTitle {
                        title
                    }
                }
                ownershipFundingInfo {
                    uri
                }
                actionableFeedback {
                    uri
                }
                corrections {
                    uri
                }
                ethics {
                    uri
                }
                diversity {
                    uri
                }
                diversityStaffingReport {
                    uri
                }
            }
        }
    }
}
```

-   `enabled` is the Yoast SEO setting for schema output. It doesn't reflect schema turned off in code.
-   A policy is `null` when no page is chosen, or when the page is unpublished, password protected or not available in GraphQL.
-   The organization email, phone number and VAT, tax and other business IDs are not exposed, as sites may not have made them public.

### Schema Aggregation

Returns the combined, deduplicated schema for a whole content type. This needs Yoast SEO 27.1 or later with its Schema Aggregation feature turned on; `enabled` is `false` and the other fields are `null` when it is off.

```graphql
query GetSchemaAggregation {
    seo {
        schemaAggregation {
            enabled
            map {
                contentType
                page
                url
                lastModified
            }
            raw(contentType: POST, page: 1)
        }
    }
}
```

-   `map` lists the available pages for each content type. Its URLs point to the WordPress REST API.
-   `raw` is a JSON string. It is `"[]"` past the last page, and `null` for content types excluded from search results.
-   Yoast sets the page size (1,000 posts, or 100 for products). Change it with Yoast's `wpseo_schema_aggregator_per_page` and `wpseo_schema_aggregator_per_page_big` filters.
-   One request can read up to 5 different pages. Change this with the `wp_gql_seo_schema_aggregation_max_pages` filter.

### llms.txt

Returns the llms.txt file Yoast SEO generates, so a headless front end can serve it from its own domain.

```graphql
query GetLlmsTxt {
    seo {
        llmsTxt {
            enabled
            url
            content
        }
    }
}
```

-   All fields except `enabled` are `null` when the feature is off in Yoast SEO.
-   `url` uses the WordPress home URL (Site Address).
-   `content` is read from the file on the server, without its byte order mark. A file you wrote or edited yourself is returned as it is.
-   `content` is `null` while `enabled` is `true` if the file doesn't exist, for example because Yoast SEO couldn't write to the server. On multisite, or when the file is in a folder that could belong to another site (such as the document root when your site is at `example.com/blog`), it is also `null` if the file isn't the one Yoast SEO last wrote for that site. That includes files edited by hand.
-   If Yoast SEO writes the file somewhere else through its `wpseo_llmstxt_filesystem_path` filter, the same filter is used to find it.

### contentNode and nodeByUri

```graphql
contentNode(id: "1", idType: DATABASE_ID) {
    id
    contentTypeName
    seo {
      title
      metaDesc
    }
  }
  node(id: "cG9zdDox",) {
    ... on NodeWithTitle {
      seo {
        title
        metaDesc
      }
    }

  }
  nodeByUri(uri: "/") {
    ... on NodeWithTitle {
      seo {
        title
        metaDesc
      }
    }
  }
```

## Support

[Open an issue](https://github.com/ashhitch/wp-graphql-yoast-seo/issues)

[Twitter: @ash_hitchcock](https://twitter.com/ash_hitchcock)

> Please Note: Yoast and WPGraphQL and their logos are copyright to their respective owners.
