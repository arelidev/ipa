<?php
/**
 * Early-Bird / Super Early-Bird discounts (dollars off the regular Arlo price).
 * Display only — the actual discounts applied at checkout are configured in Arlo.
 */
if ( ! defined( 'IPA_EARLY_BIRD_DISCOUNT' ) ) {
    define( 'IPA_EARLY_BIRD_DISCOUNT', 75 );
}
if ( ! defined( 'IPA_SUPER_EARLY_BIRD_DISCOUNT' ) ) {
    define( 'IPA_SUPER_EARLY_BIRD_DISCOUNT', 150 );
}

/**
 * Generates an early bird widget displaying the unique offers for specified IPA Arlo events.
 *
 * @param array $atts {
 *     An array of attributes to filter and customize the widget content.
 *
 * @type string|bool $presenter Optional. Filter events by a specific presenter. Default false.
 * @type string|bool $template Optional. Filter events by template. Supports comma-separated values (e.g., "C1,C2" or "Virtual,On-demand"). Default false.
 * @type bool $filters Optional. Flag to enable or disable additional filters. Default true.
 * @type bool $single Optional. Flag to indicate if a single event should be displayed. Default false.
 * @type bool $regular_only Optional. Show only regular price and hide early/super bird prices. Default false.
 * @type string $el_class Optional. Additional CSS class to customize the widget's container. Default ''.
 * }
 * @return string The generated HTML output of the widget.
 */
function ipa_early_bird_widget( $atts ) {
    $atts = shortcode_atts( array(
            'presenter' => false,
            'template'  => false,
            'filters'   => true,
            'single'    => false,
            'regular_only' => false,
            'el_class'  => ''
    ), $atts );

    $regular_only = filter_var( $atts['regular_only'], FILTER_VALIDATE_BOOLEAN );

    // Replace with title
    // Hide regular/early/super

    ob_start();

    $active = false;

    $args = array(
            'post_type'        => 'ipa_arlo_events',
            'post_status'      => 'publish',
            'posts_per_page'   => - 1,
            'suppress_filters' => false,
            'meta_key'         => 'startdatetime',
            'orderby'          => 'meta_value',
            'order'            => 'ASC',
    );

    $meta_query = array();

    if ( $atts['presenter'] ) :
        $meta_query[] = array(
                'key'     => 'presenters_$_linked_presenter',
                'value'   => '"' . $atts['presenter'] . '"',
                'compare' => 'LIKE'
        );

        $active = true;
    endif;

    if ( $atts['template'] ) :
        $template_values = array_filter( array_map( 'trim', explode( ',', $atts['template'] ) ) );
        $special_templates = array();
        $template_codes = array();

        foreach ( $template_values as $template_value ) :
            if ( $template_value === "Virtual" || $template_value === "On-demand" ) :
                $special_templates[] = $template_value;
            else :
                $template_codes[] = $template_value;
            endif;
        endforeach;

        $template_query = array( 'relation' => 'OR' );

        foreach ( $special_templates as $special_template ) :
            $template_query[] = array(
                    'key'     => 'categories_$_name',
                    'value'   => $special_template,
                    'compare' => 'LIKE'
            );
        endforeach;

        if ( ! empty( $template_codes ) ) :
            if ( count( $template_codes ) === 1 ) :
                $template_query[] = array(
                        'key'     => 'templatecode',
                        'value'   => $template_codes[0],
                        'compare' => '='
                );
            else :
                $template_query[] = array(
                        'key'     => 'templatecode',
                        'value'   => $template_codes,
                        'compare' => 'IN'
                );
            endif;
        endif;

        if ( count( $template_query ) > 1 ) :
            $meta_query[] = $template_query;
        endif;

        if ( ! empty( $special_templates ) ) :
            $atts["single"] = false;
        endif;

        $active = true;
    endif;

    if ( ! empty( $meta_query ) ) :
        if ( count( $meta_query ) > 1 ) :
            $args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta_query );
        else :
            $args['meta_query'] = $meta_query;
        endif;
    endif;

    $loop = new WP_Query( $args );

    $courses = [];
    if ( $loop->have_posts() ) :
        while ( $loop->have_posts() ) : $loop->the_post();
            $course               = get_field( 'name' );
            $courses[ $course ][] = get_the_ID();
        endwhile;
    endif;

    ksort( $courses );

    wp_reset_postdata();

    if ( empty( $courses ) ) :
        ?>
        <div class="early-bird-empty">
            <?php esc_html_e( 'No courses available at this time.', 'ipa' ); ?>
        </div>
        <?php
        return ob_get_clean();
    endif;

    $multiple_courses = count( $courses ) > 1;

    foreach ( $courses as $course => $course_ids ) :
        $offers = [];
        $template_code = get_field( 'templatecode', $course_ids[0] );

        foreach ( $course_ids as $id ) :
            $advertisedOffers = get_field( 'advertisedoffers', $id );
            if ( ! is_array( $advertisedOffers ) ) :
                continue;
            endif;

            foreach ( $advertisedOffers as $offer ) :
                $offers[] = [
                    'amount'  => $offer['offeramount']['amounttaxexclusive'],
                    'post_id' => $id,
                ];
            endforeach;
        endforeach;

        $early_bird = $super_bird = false;
        $regular_price = false;
        $regular_price_post_id = false;

        if ( count( $offers ) > 0 ) :
            $regular_offer = false;

            // Offers are ordered by event start date ASC. Use the furthest-out event's price so a
            // price increase in Arlo shows as soon as new events carry it, rather than waiting for
            // older events still at the previous price to drop out of the feed.
            foreach ( array_reverse( $offers ) as $offer_data ) :
                if ( floatval( $offer_data['amount'] ) > 0 ) :
                    $regular_offer = $offer_data;
                    break;
                endif;
            endforeach;

            if ( $regular_offer ) :
                $regular_price = floatval( $regular_offer['amount'] );
                $regular_price_post_id = intval( $regular_offer['post_id'] );
                $early_bird = $regular_price - IPA_EARLY_BIRD_DISCOUNT;
                $super_bird = $regular_price - IPA_SUPER_EARLY_BIRD_DISCOUNT;
            endif;
        endif;

        if ( $regular_only ) :
            $early_bird = false;
            $super_bird = false;
        endif;

        if ( ! ( $regular_price || $early_bird || $super_bird ) ) :
            continue;
        endif;
        ?>
        <div class="early-bird-course" style="margin-bottom: 1.25rem;">
            <?php if ( $multiple_courses && $template_code ) : ?>
                <div class="early-bird-template-code">
                    <strong><?php esc_html_e( 'Course:', 'ipa' ); ?></strong>
                    <?php echo esc_html( $template_code ); ?>
                </div>
            <?php endif; ?>
            <a href="#price-information">
                <?php if ( $regular_price ) : ?>
                    <div class="regular-price-widget">
                        <div class="regular-price">
                            <span class="regular-price-label"><b><?php esc_html_e( 'Regular Price', 'ipa' ); ?></b></span>
                            <span class="regular-price-amount"><?php esc_html_e( '$' . number_format( $regular_price, 2 ) ); ?></span>
                        </div>
                    </div>
                <?php endif; ?>
                <?php if ( $early_bird ) : ?>
                    <div class="early-bird-widget">
                        <div class="early-bird-offer">
                            <span class="early-bird-offer-label"><b><?php esc_html_e( 'Early Bird Offer', 'ipa' ); ?>: </b></span>
                            <span class="early-bird-offer-amount"><?php esc_html_e( '$' . number_format( $early_bird, 2 ) ); ?></span>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ( $super_bird ) : ?>
                    <div class="super-bird-widget">
                        <div class="super-bird-offer">
                            <span class="super-bird-offer-label"><b><?php esc_html_e( 'Super Bird Offer', 'ipa' ); ?>: </b></span>
                            <span class="super-bird-offer-amount"><?php esc_html_e( '$' . number_format( $super_bird, 2 ) ); ?></span>
                        </div>
                    </div>
                <?php endif; ?>
            </a>
        </div>
        <?php
    endforeach;

    return ob_get_clean();
}

add_shortcode( 'ipa_early_bird', 'ipa_early_bird_widget' );

/**
 * Current regular price for an Arlo template code, taken from the furthest-out
 * scheduled event (same rule as the early bird widget).
 *
 * @param string $template_code Arlo template code, e.g. "DFA".
 * @return float|false
 */
function ipa_get_course_regular_price( $template_code ) {
    $events = get_posts( array(
            'post_type'        => 'ipa_arlo_events',
            'post_status'      => 'publish',
            'posts_per_page'   => - 1,
            'fields'           => 'ids',
            'suppress_filters' => false,
            'meta_key'         => 'startdatetime',
            'orderby'          => 'meta_value',
            'order'            => 'DESC',
            'meta_query'       => array(
                    array(
                            'key'     => 'templatecode',
                            'value'   => $template_code,
                            'compare' => '=',
                    ),
            ),
    ) );

    foreach ( $events as $id ) :
        $offers = get_field( 'advertisedoffers', $id );
        if ( ! is_array( $offers ) ) :
            continue;
        endif;

        foreach ( $offers as $offer ) :
            $amount = floatval( $offer['offeramount']['amounttaxexclusive'] ?? 0 );
            if ( $amount > 0 ) :
                return $amount;
            endif;
        endforeach;
    endforeach;

    return false;
}

/**
 * Formats a dollar amount without trailing ".00" (e.g. "$725", "$347.50").
 */
function ipa_format_price( $amount ) {
    $decimals = ( floor( $amount ) == $amount ) ? 0 : 2;

    return '$' . number_format( $amount, $decimals );
}

/**
 * [ipa_price_info template="DFA"]
 * Outputs "Super Early-Bird Price: $650 / Early-Bird Price: $725 / Regular Price: $800"
 * using the current Arlo price. Add regular_only="true" to show only the regular price.
 * Outputs nothing when the course has no scheduled events in Arlo.
 */
function ipa_price_info_shortcode( $atts ) {
    $atts = shortcode_atts( array(
            'template'     => '',
            'regular_only' => false,
    ), $atts );

    $template = trim( $atts['template'] );
    if ( '' === $template ) :
        return '';
    endif;

    $regular = ipa_get_course_regular_price( $template );
    if ( ! $regular ) :
        return '';
    endif;

    if ( filter_var( $atts['regular_only'], FILTER_VALIDATE_BOOLEAN ) ) :
        return esc_html( 'Regular Price: ' . ipa_format_price( $regular ) );
    endif;

    return esc_html( sprintf(
            'Super Early-Bird Price: %s / Early-Bird Price: %s / Regular Price: %s',
            ipa_format_price( $regular - IPA_SUPER_EARLY_BIRD_DISCOUNT ),
            ipa_format_price( $regular - IPA_EARLY_BIRD_DISCOUNT ),
            ipa_format_price( $regular )
    ) );
}

add_shortcode( 'ipa_price_info', 'ipa_price_info_shortcode' );

/**
 * [ipa_discount tier="super"] → "$150", [ipa_discount tier="early"] → "$75"
 * For use in "Register early and save ..." copy so it follows the discount constants.
 */
function ipa_discount_shortcode( $atts ) {
    $atts = shortcode_atts( array( 'tier' => 'early' ), $atts );

    // Editors paste curly quotes (tier=”super”), which WP's attribute parser keeps as part of the value.
    $tier = strtolower( trim( html_entity_decode( $atts['tier'], ENT_QUOTES, 'UTF-8' ), " \t\"'“”‘’″" ) );

    $amount = ( 'super' === $tier ) ? IPA_SUPER_EARLY_BIRD_DISCOUNT : IPA_EARLY_BIRD_DISCOUNT;

    return esc_html( ipa_format_price( $amount ) );
}

add_shortcode( 'ipa_discount', 'ipa_discount_shortcode' );
