<?php
/**
 * Address-based region and radius searches.
 */

namespace Directorist\Location_Upload_Recovery_Hotfix\Address_Region_Search;

defined( 'ABSPATH' ) || exit;

add_filter( 'atbdp_listing_search_query_argument', __NAMESPACE__ . '\\filter_location_query', 30 );

function enabled() {
    /**
     * Opt in to country and US state searches that ignore the address radius.
     */
    return (bool) apply_filters( 'directorist_enable_address_region_search', false );
}

function input( $key ) {
	// phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- Public search input is sanitized after the scalar check below.
    $value = $_POST[ $key ] ?? $_GET[ $key ] ?? $_REQUEST[ $key ] ?? '';
    return is_string( $value ) ? trim( sanitize_text_field( wp_unslash( $value ) ) ) : '';
}

function regions() {
    $aliases   = [
        'US' => [ 'United States of America', 'USA', 'US', 'U.S.', 'U.S.A.' ],
        'GB' => [ 'UK', 'U.K.', 'Great Britain' ],
        'NL' => [ 'The Netherlands' ],
        'CZ' => [ 'Czechia', 'Czech Republic' ],
        'KR' => [ 'South Korea', 'Republic of Korea' ],
        'AE' => [ 'UAE' ],
    ];
    $countries = array_map(
        static function ( $name ) {
            return [ trim( $name ) ];
        }, atbdp_country_code_to_name()
    );

    foreach ( $aliases as $code => $names ) {
        $countries[ $code ] = array_merge( $countries[ $code ], $names );
    }

    $states = [
        'AL' => 'Alabama',
        'AK' => 'Alaska',
        'AZ' => 'Arizona',
        'AR' => 'Arkansas',
        'CA' => 'California',
        'CO' => 'Colorado',
        'CT' => 'Connecticut',
        'DE' => 'Delaware',
        'DC' => 'District of Columbia',
        'FL' => 'Florida',
        'GA' => 'Georgia',
        'HI' => 'Hawaii',
        'ID' => 'Idaho',
        'IL' => 'Illinois',
        'IN' => 'Indiana',
        'IA' => 'Iowa',
        'KS' => 'Kansas',
        'KY' => 'Kentucky',
        'LA' => 'Louisiana',
        'ME' => 'Maine',
        'MD' => 'Maryland',
        'MA' => 'Massachusetts',
        'MI' => 'Michigan',
        'MN' => 'Minnesota',
        'MS' => 'Mississippi',
        'MO' => 'Missouri',
        'MT' => 'Montana',
        'NE' => 'Nebraska',
        'NV' => 'Nevada',
        'NH' => 'New Hampshire',
        'NJ' => 'New Jersey',
        'NM' => 'New Mexico',
        'NY' => 'New York',
        'NC' => 'North Carolina',
        'ND' => 'North Dakota',
        'OH' => 'Ohio',
        'OK' => 'Oklahoma',
        'OR' => 'Oregon',
        'PA' => 'Pennsylvania',
        'RI' => 'Rhode Island',
        'SC' => 'South Carolina',
        'SD' => 'South Dakota',
        'TN' => 'Tennessee',
        'TX' => 'Texas',
        'UT' => 'Utah',
        'VT' => 'Vermont',
        'VA' => 'Virginia',
        'WA' => 'Washington',
        'WV' => 'West Virginia',
        'WI' => 'Wisconsin',
        'WY' => 'Wyoming',
    ];

    return [
        'countries' => $countries,
        'states'    => $states,
    ];
}

function aliases( $name ) {
    return strtolower( trim( preg_replace( '/[.,]+/', ' ', preg_replace( '/(?<=\pL)\.(?=\pL|$)/u', '', remove_accents( $name ) ) ) ) );
}

function name_pattern( array $names ) {
    return '(?:' . implode(
        '|', array_map(
            static function ( $name ) {
                return str_replace( ' ', '[[:space:]]+', preg_quote( $name, '/' ) );
            }, $names
        )
    ) . ')';
}

function address_region_pattern( $address ) {
    $data          = regions();
    $parts         = array_map( 'trim', explode( ',', $address ) );
    $first         = aliases( $parts[0] );
    $last          = aliases( end( $parts ) );
    $us            = $data['countries']['US'];
    $us_names      = array_map( __NAMESPACE__ . '\\aliases', $us );
    $is_us         = in_array( $last, $us_names, true );
    $state_pattern = '';
    if ( count( $parts ) === 1 || ( count( $parts ) === 2 && $is_us ) ) {
        foreach ( $data['states'] as $code => $name ) {
            if ( in_array( $first, [ strtolower( $code ), strtolower( $name ) ], true ) ) {
                $state_pattern = name_pattern( [ $code, $name ] );
                break;
            }
        }
    }
    $separator  = '[[:space:],]+';
    $us_country = name_pattern( $us );
    $postal     = '(?:' . $separator . '[0-9]{5}(?:-[0-9]{4})?)?';
    $us_end     = $postal . '(?:' . $separator . $us_country . ')?[[:space:]]*$';
    if ( $state_pattern ) {
        return '(^|' . $separator . ')' . $state_pattern . $us_end;
    }
    if ( count( $parts ) !== 1 ) {
        return '';
    }
    foreach ( $data['countries'] as $code => $names ) {
        if ( ! in_array( $first, array_map( __NAMESPACE__ . '\\aliases', $names ), true ) ) {
            continue;
        }
        if ( 'US' === $code ) {
            $state_names = array_merge( array_keys( $data['states'] ), array_values( $data['states'] ) );
            return '(^|' . $separator . ')(?:' . name_pattern( $state_names ) . $us_end . '|' . $us_country . '[[:space:]]*$)';
        }
        return '(^|' . $separator . ')' . name_pattern( $names ) . '[[:space:]]*$';
    }
    return '';
}

function without_address_matching( array $conditions ) {
    foreach ( $conditions as $index => $condition ) {
        if ( ! is_array( $condition ) ) {
            continue;
        }
        if ( '_address' === ( $condition['key'] ?? '' ) ) {
            unset( $conditions[ $index ] );
            continue;
        }
        if ( ! isset( $condition['key'] ) ) {
            $nested = without_address_matching( $condition );
            if ( ! array_diff_key( $nested, [ 'relation' => true ] ) ) {
                unset( $conditions[ $index ] );
                continue;
            }
            $conditions[ $index ] = $nested;
        }
    }
    return $conditions;
}

function replace_address_matching( array $args, array $clause = [] ) {
    $meta     = without_address_matching( $args['meta_query'] ?? [] );
    $relation = $meta['relation'] ?? 'AND';
    unset( $meta['relation'] );
    if ( ! $clause && ! $meta ) {
        unset( $args['meta_query'] );
        return $args;
    }
    $meta               = $meta ? [ 'relation' => $relation ] + $meta : [];
    $args['meta_query'] = $clause && $meta ? [ 'relation' => 'AND', $meta, $clause ] : ( $clause ? [ $clause ] : $meta );
    return $args;
}

function filter_location_query( array $args ) {
    if ( ! enabled() ) {
        return $args;
    }

    $address = input( 'address' );
    if ( '' === $address || strlen( $address ) > 180 ) {
        return $args;
    }

    $pattern = address_region_pattern( $address );
    if ( $pattern ) {
        unset( $args['atbdp_geo_query'] );
        if ( 'distance' === ( $args['orderby'] ?? null ) ) {
            unset( $args['orderby'], $args['order'] );
        }
        return replace_address_matching(
            $args, [
                'key'     => '_address',
                'value'   => $pattern,
                'compare' => 'REGEXP',
            ]
        );
    }

    $range = input( 'miles' );
    if ( ! preg_match( '/^(?:(\d+(?:\.\d+)?)-)?(\d+(?:\.\d+)?)$/D', $range, $match ) ) {
        return $args;
    }
    $minimum = (float) $match[1];
    $maximum = (float) $match[2];
    if ( $maximum <= 0 || $maximum > 10000 || $minimum > $maximum ) {
        return $args;
    }

    $coordinates = [ input( 'cityLat' ), input( 'cityLng' ) ];
    if ( ! valid_coordinates( $coordinates ) ) {
        if ( ! preg_match( '/\d/u', $address ) ) {
            return $args;
        }
        $coordinates = resolve_openstreet_address( $address );
        if ( ! valid_coordinates( $coordinates ) ) {
            return $args;
        }
    }

    $distance                = $args['atbdp_geo_query'] ?? [];
    $directory               = input( 'directory_type' );
    $term                    = $directory ? get_term_by( ctype_digit( $directory ) ? 'id' : 'slug', $directory, ATBDP_DIRECTORY_TYPE ) : false;
    $directory_id            = $term ? $term->term_id : directorist_get_default_directory();
    $settings                = get_term_meta( $directory_id, 'search_form_fields', true );
    $units                   = $settings['fields']['radius_search']['radius_search_unit'] ?? get_directorist_option( 'radius_search_unit', 'miles' );
    $args['atbdp_geo_query'] = [
        'lat_field'    => '_manual_lat',
        'lng_field'    => '_manual_lng',
        'latitude'     => (float) $coordinates[0],
        'longitude'    => (float) $coordinates[1],
        'min_distance' => $minimum,
        'max_distance' => $maximum,
        'units'        => $distance['units'] ?? $units,
    ];
    if ( in_array( input( 'sort' ), [ 'distance-asc', 'nearby' ], true ) || 'distance-asc' === input( 'sort_by' ) ) {
        $args['orderby'] = 'distance';
        $args['order']   = 'ASC';
    }
    return replace_address_matching( $args );
}

function valid_coordinates( array $coordinates ) {
    return is_numeric( $coordinates[0] ?? null ) && is_numeric( $coordinates[1] ?? null )
        && abs( (float) $coordinates[0] ) <= 90 && abs( (float) $coordinates[1] ) <= 180;
}

function resolve_openstreet_address( $address ) {
    if ( 'openstreet' !== get_directorist_option( 'select_listing_map' ) ) {
        return [];
    }
    $endpoint = apply_filters( 'directorist_openstreet_autocomplete_url', '' );
    if ( ! is_string( $endpoint ) || '' === $endpoint ) {
        return [];
    }

    // Use the US for an unqualified five-digit ZIP in this opt-in search mode.
    if ( preg_match( '/^(\d{5})(?:-\d{4})?$/D', $address, $zip ) ) {
        $address = $zip[1] . ', United States';
    }
    $cache_key = 'directorist_hotfix_address_geo_' . hash( 'sha256', $endpoint . '|' . strtolower( $address ) );
    $cached    = get_transient( $cache_key );
    if ( is_array( $cached ) ) {
        return $cached;
    }
    $rest_base = rest_url();
    // Dispatch same-site REST providers without making a loopback HTTP request.
    if ( 0 === strpos( $endpoint, $rest_base ) && false === strpos( $endpoint, '?' ) ) {
        $request = new \WP_REST_Request( 'GET', '/' . ltrim( substr( $endpoint, strlen( $rest_base ) ), '/' ) );
        $request->set_query_params( [ 'q' => $address, 'limit' => 1 ] );
        $response = rest_do_request( $request );
        $results  = $response->is_error() ? [] : $response->get_data();
    } else {
        $url      = add_query_arg( [ 'q' => rawurlencode( $address ), 'format' => 'json', 'limit' => 1 ], $endpoint );
        $response = wp_safe_remote_get( $url, [ 'timeout' => 3, 'redirection' => 0, 'limit_response_size' => 16384 ] );
        $results  = 200 === wp_remote_retrieve_response_code( $response )
            ? json_decode( wp_remote_retrieve_body( $response ), true )
            : [];
    }
    $result      = $results[0] ?? [];
    $coordinates = [ $result['lat'] ?? null, $result['lon'] ?? null ];
    if ( ! valid_coordinates( $coordinates ) ) {
        return [];
    }
    set_transient( $cache_key, $coordinates, HOUR_IN_SECONDS );
    return $coordinates;
}
