<?php
/**
 * Schema type definitions
 *
 * @package WP_Graphql_YOAST_SEO
 */

if (!defined('ABSPATH')) {
    exit();
}

add_action('graphql_register_types', function () {
    $post_types = \WPGraphQL::get_allowed_post_types();
    $taxonomies = \WPGraphQL::get_allowed_taxonomies();

    $allTypes = wp_gql_seo_build_content_types($post_types);
    $allTaxonomies = wp_gql_seo_build_taxonomy_types($taxonomies);

    // If WooCommerce installed then add these post types and taxonomies
    if (class_exists('\WooCommerce')) {
        array_push($post_types, 'product');
        array_push($taxonomies, 'productCategory');
    }

    register_graphql_enum_type('SEOCardType', [
        'description' => __('Types of cards', 'wp-graphql-yoast-seo'),
        'values' => [
            'summary_large_image' => [
                'value' => 'summary_large_image',
            ],
            'summary' => [
                'value' => 'summary',
            ],
        ],
    ]);

    register_graphql_object_type('SEOPostTypeSchema', [
        'description' => __('The Schema types', 'wp-graphql-yoast-seo'),
        'fields' => [
            'pageType' => ['type' => ['list_of' => 'String']],
            'articleType' => ['type' => ['list_of' => 'String']],
            'raw' => ['type' => 'String'],
        ],
    ]);
    register_graphql_object_type('SEOTaxonomySchema', [
        'description' => __('The Schema types for Taxonomy', 'wp-graphql-yoast-seo'),
        'fields' => [
            'raw' => ['type' => 'String'],
        ],
    ]);

    $baseSEOFields = [
        'title' => ['type' => 'String'],
        'metaDesc' => ['type' => 'String'],
        'focuskw' => ['type' => 'String'],
        'metaKeywords' => ['type' => 'String'],
        'metaRobotsNoindex' => ['type' => 'String'],
        'metaRobotsNofollow' => ['type' => 'String'],
        'robots' => ['type' => 'SEORobots'],
        'opengraphTitle' => ['type' => 'String'],
        'opengraphUrl' => ['type' => 'String'],
        'opengraphSiteName' => ['type' => 'String'],
        'opengraphType' => ['type' => 'String'],
        'opengraphAuthor' => ['type' => 'String'],
        'opengraphPublisher' => ['type' => 'String'],
        'opengraphPublishedTime' => ['type' => 'String'],
        'opengraphModifiedTime' => ['type' => 'String'],
        'opengraphDescription' => ['type' => 'String'],
        'opengraphImage' => ['type' => 'MediaItem'],
        'opengraphLocale' => ['type' => 'String'],
        'opengraphFbAppId' => ['type' => 'String'],
        'opengraphEnabled' => ['type' => 'Boolean'],
        'twitterTitle' => ['type' => 'String'],
        'twitterDescription' => ['type' => 'String'],
        'twitterCardType' => ['type' => 'String'],
        'twitterImage' => ['type' => 'MediaItem'],
        'twitterCreator' => ['type' => 'String'],
        'twitterSite' => ['type' => 'String'],
        'canonical' => ['type' => 'String'],
        'breadcrumbs' => ['type' => ['list_of' => 'SEOPostTypeBreadcrumbs']],
        'cornerstone' => ['type' => 'Boolean'],
        'fullHead' => ['type' => 'String'],
        'head' => ['type' => 'SEOHead'],
        'relNext' => ['type' => 'String'],
        'relPrev' => ['type' => 'String'],
        'breadcrumbTitle' => ['type' => 'String'],
        'objectPublishedAt' => ['type' => 'String'],
        'objectLastModified' => ['type' => 'String'],
        'language' => ['type' => 'String'],
        'region' => ['type' => 'String'],
    ];

    register_graphql_object_type('TaxonomySEO', [
        'fields' => array_merge($baseSEOFields, [
            'schema' => ['type' => 'SEOTaxonomySchema'],
            'analysis' => ['type' => 'SEOAnalysis'],
        ]),
    ]);

    register_graphql_object_type('PostTypeSEO', [
        'fields' => array_merge($baseSEOFields, [
            'readingTime' => ['type' => 'Float'],
            'schema' => ['type' => 'SEOPostTypeSchema'],
            'analysis' => ['type' => 'SEOAnalysis'],
        ]),
    ]);

    register_graphql_object_type('SEOPostTypeBreadcrumbs', [
        'fields' => [
            'url' => ['type' => 'String'],
            'text' => ['type' => 'String'],
        ],
    ]);

    register_graphql_object_type('SEORobots', [
        'description' => __('The Yoast SEO robots directives', 'wp-graphql-yoast-seo'),
        'fields' => [
            'noindex' => ['type' => 'String'],
            'nofollow' => ['type' => 'String'],
            'noarchive' => ['type' => 'Boolean'],
            'noimageindex' => ['type' => 'Boolean'],
            'nosnippet' => ['type' => 'Boolean'],
        ],
    ]);

    register_graphql_object_type('SEOAnalysis', [
        'description' => __('The Yoast SEO analysis scores and link counts', 'wp-graphql-yoast-seo'),
        'fields' => [
            'keywordScore' => ['type' => 'Int'],
            'readabilityScore' => ['type' => 'Int'],
            'inclusiveLanguageScore' => ['type' => 'Int'],
            'linkCount' => ['type' => 'Int'],
            'incomingLinkCount' => ['type' => 'Int'],
        ],
    ]);

    register_graphql_object_type('SEOHead', [
        'description' => __('The Yoast SEO head output as structured HTML and JSON', 'wp-graphql-yoast-seo'),
        'fields' => [
            'html' => ['type' => 'String'],
            'json' => ['type' => 'String'],
        ],
    ]);

    register_graphql_object_type('SEOGlobalMetaHome', [
        'description' => __('The Yoast SEO homepage data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'title' => ['type' => 'String'],
            'description' => ['type' => 'String'],
        ],
    ]);
    register_graphql_object_type('SEOGlobalMetaAuthor', [
        'description' => __('The Yoast SEO Author data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'title' => ['type' => 'String'],
            'description' => ['type' => 'String'],
            'noindex' => ['type' => 'Boolean'],
            'noindexNoPosts' => ['type' => 'Boolean'],
            'social' => ['type' => 'SEOSocialArchive'],
        ],
    ]);
    register_graphql_object_type('SEOGlobalMetaDate', [
        'description' => __('The Yoast SEO Date data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'title' => ['type' => 'String'],
            'description' => ['type' => 'String'],
            'noindex' => ['type' => 'Boolean'],
            'social' => ['type' => 'SEOSocialArchive'],
        ],
    ]);
    register_graphql_object_type('SEOGlobalMetaSearch', [
        'description' => __('The Yoast SEO search results data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'title' => ['type' => 'String'],
        ],
    ]);
    register_graphql_object_type('SEOGlobalMetaConfig', [
        'description' => __('The Yoast SEO meta config data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'separator' => ['type' => 'String'],
        ],
    ]);
    register_graphql_object_type('SEOGlobalMeta404', [
        'description' => __('The Yoast SEO meta 404 data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'title' => ['type' => 'String'],
            'breadcrumb' => ['type' => 'String'],
        ],
    ]);
    register_graphql_object_type('SEOGlobalMeta', [
        'description' => __('The Yoast SEO meta data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'homepage' => ['type' => 'SEOGlobalMetaHome'],
            'author' => ['type' => 'SEOGlobalMetaAuthor'],
            'date' => ['type' => 'SEOGlobalMetaDate'],
            'search' => ['type' => 'SEOGlobalMetaSearch'],
            'config' => ['type' => 'SEOGlobalMetaConfig'],
            'notFound' => ['type' => 'SEOGlobalMeta404'],
        ],
    ]);

    register_graphql_object_type('SEOSchemaPolicies', [
        'description' => __(
            'The publishing policy pages chosen in the Yoast SEO settings. A policy is null when no page is chosen, or when the page is unpublished, password protected or not available in GraphQL.',
            'wp-graphql-yoast-seo'
        ),
        'fields' => [
            'publishingPrinciples' => [
                'type' => 'ContentNode',
                'description' => __('The publishing principles page', 'wp-graphql-yoast-seo'),
            ],
            'ownershipFundingInfo' => [
                'type' => 'ContentNode',
                'description' => __('The ownership and funding information page', 'wp-graphql-yoast-seo'),
            ],
            'actionableFeedback' => [
                'type' => 'ContentNode',
                'description' => __('The actionable feedback policy page', 'wp-graphql-yoast-seo'),
            ],
            'corrections' => [
                'type' => 'ContentNode',
                'description' => __('The corrections policy page', 'wp-graphql-yoast-seo'),
            ],
            'ethics' => [
                'type' => 'ContentNode',
                'description' => __('The ethics policy page', 'wp-graphql-yoast-seo'),
            ],
            'diversity' => [
                'type' => 'ContentNode',
                'description' => __('The diversity policy page', 'wp-graphql-yoast-seo'),
            ],
            'diversityStaffingReport' => [
                'type' => 'ContentNode',
                'description' => __('The diversity staffing report page', 'wp-graphql-yoast-seo'),
            ],
        ],
    ]);

    register_graphql_object_type('SEOSchema', [
        'description' => __('The Yoast SEO schema data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'companyName' => ['type' => 'String'],
            'personName' => ['type' => 'String'],
            'companyOrPerson' => ['type' => 'String'],
            'companyLogo' => ['type' => 'MediaItem'],
            'personLogo' => ['type' => 'MediaItem'],
            'logo' => ['type' => 'MediaItem'],
            'siteName' => ['type' => 'String'],
            'wordpressSiteName' => ['type' => 'String'],
            'siteUrl' => ['type' => 'String'],
            'homeUrl' => ['type' => 'String'],
            'inLanguage' => ['type' => 'String'],
            'enabled' => [
                'type' => 'Boolean',
                'description' => __(
                    'Whether schema output is enabled in the Yoast SEO settings',
                    'wp-graphql-yoast-seo'
                ),
            ],
            'alternateSiteName' => [
                'type' => 'String',
                'description' => __('The alternate website name', 'wp-graphql-yoast-seo'),
            ],
            'companyAlternateName' => [
                'type' => 'String',
                'description' => __('The alternate organization name', 'wp-graphql-yoast-seo'),
            ],
            'policies' => [
                'type' => 'SEOSchemaPolicies',
                'description' => __('The publishing policy pages', 'wp-graphql-yoast-seo'),
            ],
        ],
    ]);

    register_graphql_object_type('SEOWebmaster', [
        'description' => __('The Yoast SEO  webmaster fields', 'wp-graphql-yoast-seo'),
        'fields' => [
            'baiduVerify' => ['type' => 'String'],
            'googleVerify' => ['type' => 'String'],
            'msVerify' => ['type' => 'String'],
            'yandexVerify' => ['type' => 'String'],
        ],
    ]);

    register_graphql_object_type('SEOBreadcrumbs', [
        'description' => __('The Yoast SEO breadcrumb config', 'wp-graphql-yoast-seo'),
        'fields' => [
            'enabled' => ['type' => 'Boolean'],
            'boldLast' => ['type' => 'Boolean'],
            'showBlogPage' => ['type' => 'Boolean'],
            'notFoundText' => ['type' => 'String'],
            'archivePrefix' => ['type' => 'String'],
            'homeText' => ['type' => 'String'],
            'prefix' => ['type' => 'String'],
            'searchPrefix' => ['type' => 'String'],
            'separator' => ['type' => 'String'],
        ],
    ]);

    register_graphql_object_type('SEOSocialFacebook', [
        'fields' => [
            'url' => ['type' => 'String'],
            'defaultImage' => ['type' => 'MediaItem'],
        ],
    ]);

    register_graphql_object_type('SEOSocialTwitter', [
        'fields' => [
            'username' => ['type' => 'String'],
            'cardType' => ['type' => 'SEOCardType'],
            'enabled' => ['type' => 'Boolean'],
        ],
    ]);

    register_graphql_object_type('SEOSocialInstagram', [
        'fields' => [
            'url' => ['type' => 'String'],
        ],
    ]);
    register_graphql_object_type('SEOSocialLinkedIn', [
        'fields' => [
            'url' => ['type' => 'String'],
        ],
    ]);
    register_graphql_object_type('SEOSocialMastodon', [
        'fields' => [
            'url' => ['type' => 'String'],
        ],
    ]);
    register_graphql_object_type('SEOSocialMySpace', [
        'fields' => [
            'url' => ['type' => 'String'],
        ],
    ]);

    register_graphql_object_type('SEOSocialPinterest', [
        'fields' => [
            'url' => ['type' => 'String'],
            'metaTag' => ['type' => 'String'],
        ],
    ]);

    register_graphql_object_type('SEOSocialYoutube', [
        'fields' => [
            'url' => ['type' => 'String'],
        ],
    ]);
    register_graphql_object_type('SEOSocialWikipedia', [
        'fields' => [
            'url' => ['type' => 'String'],
        ],
    ]);

    register_graphql_object_type('SEOSocial', [
        'description' => __('The Yoast SEO Social media links', 'wp-graphql-yoast-seo'),
        'fields' => [
            'facebook' => ['type' => 'SEOSocialFacebook'],
            'twitter' => ['type' => 'SEOSocialTwitter'],
            'instagram' => ['type' => 'SEOSocialInstagram'],
            'linkedIn' => ['type' => 'SEOSocialLinkedIn'],
            'mastodon' => ['type' => 'SEOSocialMastodon'],
            'mySpace' => ['type' => 'SEOSocialMySpace'],
            'pinterest' => ['type' => 'SEOSocialPinterest'],
            'youTube' => ['type' => 'SEOSocialYoutube'],
            'wikipedia' => ['type' => 'SEOSocialWikipedia'],
            'otherSocials' => [
                'type' => [
                    'list_of' => 'String',
                ],
            ],
        ],
    ]);

    register_graphql_object_type('SEORedirect', [
        'description' => __('The Yoast redirect data  (Yoast Premium only)', 'wp-graphql-yoast-seo'),
        'fields' => [
            'origin' => ['type' => 'String'],
            'target' => ['type' => 'String'],
            'type' => ['type' => 'Int'],
            'format' => ['type' => 'String'],
        ],
    ]);

    register_graphql_object_type('SEOOpenGraphFrontPage', [
        'description' => __('The Open Graph Front page data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'title' => ['type' => 'String'],
            'description' => ['type' => 'String'],
            'image' => ['type' => 'MediaItem'],
        ],
    ]);

    register_graphql_object_type('SEOOpenGraph', [
        'description' => __('The Open Graph data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'defaultImage' => ['type' => 'MediaItem'],
            'frontPage' => ['type' => 'SEOOpenGraphFrontPage'],
            'enabled' => ['type' => 'Boolean'],
        ],
    ]);

    register_graphql_object_type('SEOSocialArchive', [
        'description' => __('The Yoast SEO Premium social settings for an archive', 'wp-graphql-yoast-seo'),
        'fields' => [
            'title' => ['type' => 'String'],
            'description' => ['type' => 'String'],
            'image' => ['type' => 'MediaItem'],
        ],
    ]);

    register_graphql_object_type('SEOContentTypeArchive', [
        'description' => __('The Yoast SEO search appearance content types fields', 'wp-graphql-yoast-seo'),
        'fields' => [
            'hasArchive' => ['type' => 'Boolean'],
            'title' => ['type' => 'String'],
            'archiveLink' => ['type' => 'String'],
            'metaDesc' => ['type' => 'String'],
            'metaRobotsNoindex' => ['type' => 'Boolean'],
            'metaRobotsNofollow' => ['type' => 'Boolean'],
            'metaRobotsIndex' => ['type' => 'String'],
            'metaRobotsFollow' => ['type' => 'String'],
            'breadcrumbTitle' => ['type' => 'String'],
            'fullHead' => ['type' => 'String'],
            'head' => ['type' => 'SEOHead'],
            'social' => ['type' => 'SEOSocialArchive'],
        ],
    ]);
    register_graphql_object_type('SEOContentType', [
        'description' => __('The Yoast SEO search appearance content types fields', 'wp-graphql-yoast-seo'),
        'fields' => [
            'title' => ['type' => 'String'],
            'metaDesc' => ['type' => 'String'],
            'metaRobotsNoindex' => ['type' => 'Boolean'],
            'schemaType' => ['type' => 'String'],
            'articleType' => ['type' => 'String'],
            'schema' => ['type' => 'SEOPageInfoSchema'],
            'archive' => ['type' => 'SEOContentTypeArchive'],
        ],
    ]);

    register_graphql_object_type('SEOContentTypes', [
        'description' => __('The Yoast SEO search appearance content types', 'wp-graphql-yoast-seo'),
        'fields' => $allTypes,
    ]);

    register_graphql_object_type('SEOTaxonomyTypeArchive', [
        'description' => __('The Yoast SEO search appearance Taxonomy types fields', 'wp-graphql-yoast-seo'),
        'fields' => [
            'title' => ['type' => 'String'],
            'metaDesc' => ['type' => 'String'],
            'metaRobotsNoindex' => ['type' => 'Boolean'],
            'social' => ['type' => 'SEOSocialArchive'],
        ],
    ]);
    register_graphql_object_type('SEOTaxonomyType', [
        'description' => __('The Yoast SEO search appearance Taxonomy types fields', 'wp-graphql-yoast-seo'),
        'fields' => [
            'archive' => ['type' => 'SEOTaxonomyTypeArchive'],
        ],
    ]);

    register_graphql_object_type('SEOTaxonomyTypes', [
        'description' => __('The Yoast SEO archive configuration data for taxonomies', 'wp-graphql-yoast-seo'),
        'fields' => $allTaxonomies,
    ]);

    register_graphql_object_type('SEOAdvanced', [
        'description' => __('The Yoast SEO advanced site configuration', 'wp-graphql-yoast-seo'),
        'fields' => [
            'siteType' => ['type' => 'String'],
            'environmentType' => ['type' => 'String'],
            'hasMultipleAuthors' => ['type' => 'Boolean'],
            'xmlSitemapEnabled' => ['type' => 'Boolean'],
            'indexNowEnabled' => ['type' => 'Boolean'],
            'indexNowKey' => ['type' => 'String'],
            'contentAnalysisActive' => ['type' => 'Boolean'],
            'keywordAnalysisActive' => ['type' => 'Boolean'],
            'inclusiveLanguageAnalysisActive' => ['type' => 'Boolean'],
        ],
    ]);

    register_graphql_object_type('SEOSchemaAggregationMapEntry', [
        'description' => __('A page of aggregated schema listed in the Yoast SEO schema map', 'wp-graphql-yoast-seo'),
        'fields' => [
            'contentType' => [
                'type' => 'ContentTypeEnum',
                'description' => __('The content type the page of schema covers', 'wp-graphql-yoast-seo'),
            ],
            'page' => [
                'type' => 'Int',
                'description' => __('The page number, for use with the `raw` field', 'wp-graphql-yoast-seo'),
            ],
            'url' => [
                'type' => 'String',
                'description' => __('The Yoast SEO REST API URL of the page of schema', 'wp-graphql-yoast-seo'),
            ],
            'lastModified' => [
                'type' => 'String',
                'description' => __('When content on the page was last modified', 'wp-graphql-yoast-seo'),
            ],
        ],
    ]);

    register_graphql_object_type('SEOSchemaAggregation', [
        'description' => __('The Yoast SEO schema aggregation data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'enabled' => [
                'type' => 'Boolean',
                'description' => __(
                    'Whether the schema aggregation endpoint is enabled in Yoast SEO',
                    'wp-graphql-yoast-seo'
                ),
            ],
            'map' => [
                'type' => ['list_of' => 'SEOSchemaAggregationMapEntry'],
                'description' => __(
                    'The available pages of aggregated schema. Null when schema aggregation is disabled.',
                    'wp-graphql-yoast-seo'
                ),
            ],
            'raw' => [
                'type' => 'String',
                'description' => __(
                    'A page of aggregated schema as a JSON string. Null when schema aggregation is disabled or the content type is excluded from search results.',
                    'wp-graphql-yoast-seo'
                ),
                'args' => [
                    'contentType' => [
                        'type' => ['non_null' => 'ContentTypeEnum'],
                        'description' => __('The content type to return schema for', 'wp-graphql-yoast-seo'),
                    ],
                    'page' => [
                        'type' => 'Int',
                        'defaultValue' => 1,
                        'description' => __('The page number, starting at 1', 'wp-graphql-yoast-seo'),
                    ],
                ],
            ],
        ],
    ]);

    register_graphql_object_type('SEOLlmsTxt', [
        'description' => __('The Yoast SEO llms.txt data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'enabled' => [
                'type' => 'Boolean',
                'description' => __('Whether the llms.txt feature is enabled in Yoast SEO', 'wp-graphql-yoast-seo'),
            ],
            'url' => [
                'type' => 'String',
                'description' => __(
                    'The URL of the llms.txt file. Null when the feature is disabled.',
                    'wp-graphql-yoast-seo'
                ),
            ],
            'content' => [
                'type' => 'String',
                'description' => __(
                    'The content of the llms.txt file. Null when the feature is disabled or the file cannot be found.',
                    'wp-graphql-yoast-seo'
                ),
            ],
        ],
    ]);

    register_graphql_object_type('SEOConfig', [
        'description' => __('The Yoast SEO site level configuration data', 'wp-graphql-yoast-seo'),
        'fields' => [
            'meta' => ['type' => 'SEOGlobalMeta'],
            'schema' => ['type' => 'SEOSchema'],
            'webmaster' => ['type' => 'SEOWebmaster'],
            'social' => ['type' => 'SEOSocial'],
            'breadcrumbs' => ['type' => 'SEOBreadcrumbs'],
            'redirects' => [
                'type' => [
                    'list_of' => 'SEORedirect',
                ],
            ],
            'openGraph' => ['type' => 'SEOOpenGraph'],
            'contentTypes' => ['type' => 'SEOContentTypes'],
            'taxonomyArchives' => ['type' => 'SEOTaxonomyTypes'],
            'advanced' => ['type' => 'SEOAdvanced'],
            'schemaAggregation' => ['type' => 'SEOSchemaAggregation'],
            'llmsTxt' => ['type' => 'SEOLlmsTxt'],
        ],
    ]);

    register_graphql_object_type('SEOUserSocial', [
        'fields' => [
            'facebook' => ['type' => 'String'],
            'twitter' => ['type' => 'String'],
            'instagram' => ['type' => 'String'],
            'linkedIn' => ['type' => 'String'],
            'mySpace' => ['type' => 'String'],
            'pinterest' => ['type' => 'String'],
            'youTube' => ['type' => 'String'],
            'soundCloud' => ['type' => 'String'],
            'wikipedia' => ['type' => 'String'],
            'mastodon' => ['type' => 'String'],
        ],
    ]);

    register_graphql_object_type('SEOUserSchema', [
        'description' => __('The Schema types for User', 'wp-graphql-yoast-seo'),
        'fields' => [
            'raw' => ['type' => 'String'],
            'pageType' => ['type' => ['list_of' => 'String']],
            'articleType' => ['type' => ['list_of' => 'String']],
        ],
    ]);

    register_graphql_object_type('SEOUser', [
        'fields' => [
            'title' => ['type' => 'String'],
            'metaDesc' => ['type' => 'String'],
            'metaRobotsNoindex' => ['type' => 'String'],
            'metaRobotsNofollow' => ['type' => 'String'],
            'robots' => ['type' => 'SEORobots'],
            'canonical' => ['type' => 'String'],
            'opengraphTitle' => ['type' => 'String'],
            'opengraphDescription' => ['type' => 'String'],
            'opengraphImage' => ['type' => 'MediaItem'],
            'opengraphLocale' => ['type' => 'String'],
            'opengraphFbAppId' => ['type' => 'String'],
            'opengraphEnabled' => ['type' => 'Boolean'],
            'twitterImage' => ['type' => 'MediaItem'],
            'twitterTitle' => ['type' => 'String'],
            'twitterDescription' => ['type' => 'String'],
            'twitterCreator' => ['type' => 'String'],
            'twitterSite' => ['type' => 'String'],
            'language' => ['type' => 'String'],
            'region' => ['type' => 'String'],
            'breadcrumbTitle' => ['type' => 'String'],
            'fullHead' => ['type' => 'String'],
            'head' => ['type' => 'SEOHead'],
            'relNext' => ['type' => 'String'],
            'relPrev' => ['type' => 'String'],
            'social' => ['type' => 'SEOUserSocial'],
            'schema' => ['type' => 'SEOUserSchema'],
            'analysis' => ['type' => 'SEOAnalysis'],
        ],
    ]);

    register_graphql_object_type('SEOPageInfoSchema', [
        'description' => __('The Schema for post type', 'wp-graphql-yoast-seo'),
        'fields' => [
            'raw' => ['type' => 'String'],
        ],
    ]);
    register_graphql_object_type('SEOPostTypePageInfo', [
        'description' => __('The page info SEO details', 'wp-graphql-yoast-seo'),
        'fields' => [
            'schema' => ['type' => 'SEOPageInfoSchema'],
        ],
    ]);
});
