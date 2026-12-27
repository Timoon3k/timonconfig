<?php
/**
 * Theme Customizer fields.
 *
 * @package TimonConfigs
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'customize_register',
	static function ( WP_Customize_Manager $manager ): void {
		$manager->add_section(
			'timonconfigs_home',
			array(
				'title'       => __( 'TimonConfigs site content', 'timonconfigs' ),
				'description' => __( 'Global links, homepage copy and replaceable media. FAQs and reviews use their own editor menus. Prices come from the billing catalogue. Existing text and inserted pricing patterns need a manual review when billing changes.', 'timonconfigs' ),
				'priority'    => 30,
			)
		);

		$fields = array(
			'hero_eyebrow' => array( 'label' => __( 'Hero eyebrow', 'timonconfigs' ), 'default' => 'PRECISION × CONSISTENCY × REAL SETUPS' ),
			'hero_title'   => array( 'label' => __( 'Hero title', 'timonconfigs' ), 'default' => 'XIM Matrix & Cronus Zen Configs for Apex Legends' ),
			'hero_tagline' => array( 'label' => __( 'Hero tagline', 'timonconfigs' ), 'default' => 'Play Smarter. Hit Different.' ),
			'hero_copy'    => array( 'label' => __( 'Hero description', 'timonconfigs' ), 'default' => 'Discover XIM Matrix and Cronus Zen configs for Apex Legends, Call of Duty, Fortnite, Rust and more. Explore XIM Matrix Apex Legends setups and Cronus Zen Call of Duty scripts, with controller and MnK options, installation guides, updates, and Free or VIP access.' ),
			'apex_cta' => array( 'label' => __( 'Hero Apex button label', 'timonconfigs' ), 'default' => 'Explore XIM Matrix Apex Configs' ),
			'apex_cta_url' => array( 'label' => __( 'Hero Apex destination', 'timonconfigs' ), 'default' => timonconfigs_collection_url( 'apex-legends', 'xim-matrix' ), 'url' => true ),
			'hero_cta'     => array( 'label' => __( 'Hero primary button label', 'timonconfigs' ), 'default' => 'Get Started' ),
			'hero_cta_url' => array( 'label' => __( 'Primary CTA destination', 'timonconfigs' ), 'default' => home_url( '/pricing/' ), 'url' => true ),
			'trust_access' => array( 'label' => __( 'Hero benefit 1', 'timonconfigs' ), 'default' => 'Discord Member Access' ),
			'trust_updates'=> array( 'label' => __( 'Hero benefit 2', 'timonconfigs' ), 'default' => 'Regular Updates' ),
			'trust_support'=> array( 'label' => __( 'Hero benefit 3', 'timonconfigs' ), 'default' => 'Active Support' ),
			'final_title'  => array( 'label' => __( 'Final CTA title', 'timonconfigs' ), 'default' => 'Join the TimonConfigs Community' ),
			'final_copy'   => array( 'label' => __( 'Final CTA description', 'timonconfigs' ), 'default' => 'Get access to premium configs, regular updates, and an active community.' ),
			'discord_url'  => array( 'label' => __( 'Discord community URL', 'timonconfigs' ), 'default' => 'https://discord.gg/RyvzSqrF6', 'url' => true ),
			'footer_description' => array( 'label' => __( 'Footer description', 'timonconfigs' ), 'default' => 'Professional game configs for Cronus Zen and XIM Matrix.' ),
			'x_url'        => array( 'label' => __( 'X profile URL', 'timonconfigs' ), 'default' => '', 'url' => true ),
			'youtube_url'  => array( 'label' => __( 'YouTube channel URL', 'timonconfigs' ), 'default' => '', 'url' => true ),
			'instagram_url'=> array( 'label' => __( 'Instagram profile URL', 'timonconfigs' ), 'default' => '', 'url' => true ),
			'creator_url'  => array( 'label' => __( 'Website creator URL', 'timonconfigs' ), 'default' => 'https://majewskitomasz.pl/', 'url' => true ),
		);

		foreach ( $fields as $key => $field ) {
			$manager->add_setting(
				'timonconfigs_' . $key,
				array(
					'default'           => $field['default'],
					'sanitize_callback' => isset( $field['url'] ) ? 'esc_url_raw' : 'sanitize_text_field',
				)
			);
			$manager->add_control(
				'timonconfigs_' . $key,
				array(
					'label'   => $field['label'],
					'section' => 'timonconfigs_home',
					'type'    => isset( $field['url'] ) ? 'url' : ( in_array( $key, array( 'hero_copy', 'final_copy' ), true ) ? 'textarea' : 'text' ),
				)
			);
		}


		$manager->add_setting( 'timonconfigs_hero_image', array(
			'default' => get_template_directory_uri() . '/assets/images/apex-legends-crimson-hero.webp',
			'sanitize_callback' => 'esc_url_raw',
		) );
		$manager->add_control( new WP_Customize_Image_Control( $manager, 'timonconfigs_hero_image', array(
			'label' => __( 'Hero background artwork', 'timonconfigs' ),
			'section' => 'timonconfigs_home',
		) ) );
		$manager->add_setting( 'timonconfigs_hero_alt', array( 'default' => '', 'sanitize_callback' => 'sanitize_text_field' ) );
		$manager->add_control( 'timonconfigs_hero_alt', array( 'label' => __( 'Hero image alternative text', 'timonconfigs' ), 'description' => __( 'Describe your own replacement artwork. The bundled artwork has a descriptive default.', 'timonconfigs' ), 'section' => 'timonconfigs_home', 'type' => 'text' ) );
		$manager->add_setting( 'timonconfigs_hero_motion', array( 'default' => true, 'sanitize_callback' => 'rest_sanitize_boolean' ) );
		$manager->add_control( 'timonconfigs_hero_motion', array( 'label' => __( 'Enable subtle hero atmosphere', 'timonconfigs' ), 'description' => __( 'Visitors can pause it. Reduced-motion preferences are respected.', 'timonconfigs' ), 'section' => 'timonconfigs_home', 'type' => 'checkbox' ) );
		foreach ( array( 'snow' => array( __( 'Falling snow', 'timonconfigs' ), __( 'Visitors can turn it off in the footer. It stays off when their device asks for reduced motion.', 'timonconfigs' ) ), 'hat' => array( __( 'Santa hat on the header logo', 'timonconfigs' ), __( 'Untick both winter options after the season.', 'timonconfigs' ) ) ) as $part => $labels ) {
			$manager->add_setting( 'timonconfigs_winter_' . $part, array( 'default' => true, 'sanitize_callback' => 'rest_sanitize_boolean' ) );
			$manager->add_control( 'timonconfigs_winter_' . $part, array( 'label' => $labels[0], 'description' => $labels[1], 'section' => 'timonconfigs_home', 'type' => 'checkbox' ) );
		}
		$manager->add_setting( 'timonconfigs_member_hero_image', array( 'default' => '', 'sanitize_callback' => 'esc_url_raw' ) );
		$manager->add_control( new WP_Customize_Image_Control( $manager, 'timonconfigs_member_hero_image', array( 'label' => __( 'Member profile background artwork', 'timonconfigs' ), 'section' => 'timonconfigs_home' ) ) );

		$game_images = array(
			'apex_legends'      => 'Apex Legends',
			'call_of_duty'      => 'Call of Duty',
			'fortnite'          => 'Fortnite',
			'rainbow_six_siege' => 'Rainbow Six Siege',
			'rust'              => 'Rust',
			'ea_sports_fc'      => 'EA Sports FC',
			'nba_2k'            => 'NBA 2K',
		);
		foreach ( $game_images as $game_slug => $game_name ) {
			$asset_slug = str_replace( '_', '-', $game_slug );
			$setting    = 'timonconfigs_game_' . $game_slug . '_image';
			$manager->add_setting( $setting, array(
				'default'           => get_template_directory_uri() . '/assets/images/game-' . $asset_slug . '.webp',
				'sanitize_callback' => 'esc_url_raw',
			) );
			$manager->add_control( new WP_Customize_Image_Control( $manager, $setting, array(
				'label'   => sprintf( __( '%s cover artwork', 'timonconfigs' ), $game_name ),
				'section' => 'timonconfigs_home',
			) ) );
		}

		$manager->add_setting( 'timonconfigs_vip_library_copy', array( 'default' => timonconfigs_vip_library_copy(), 'sanitize_callback' => 'sanitize_textarea_field' ) );
		$manager->add_control( 'timonconfigs_vip_library_copy', array( 'label' => __( 'VIP Lifetime script-library benefit', 'timonconfigs' ), 'description' => __( 'Shown on the VIP Lifetime card. Keep the library quantity and your valuation accurate.', 'timonconfigs' ), 'section' => 'timonconfigs_home', 'type' => 'textarea' ) );
		$plan_fields = timonconfigs_plan_defaults();
		foreach ( $plan_fields as $plan_slug => $values ) {
			foreach ( $values as $field_name => $default ) {
				$default = 'features' === $field_name ? implode( "\n", $default ) : $default;
				$setting = 'timonconfigs_plan_' . $plan_slug . '_' . $field_name;
				$manager->add_setting( $setting, array( 'default' => $default, 'sanitize_callback' => 'features' === $field_name ? 'sanitize_textarea_field' : 'sanitize_text_field' ) );
				$manager->add_control( $setting, array( 'label' => sprintf( __( '%1$s — %2$s', 'timonconfigs' ), $values['name'], ucfirst( $field_name ) ), 'section' => 'timonconfigs_home', 'type' => in_array( $field_name, array( 'description', 'features' ), true ) ? 'textarea' : 'text' ) );
			}
		}

		for ( $index = 1; $index <= 3; $index++ ) {
			foreach ( array( 'description' => 'description', 'poster_alt' => 'poster alternative text' ) as $field => $label ) {
				$key = 'timonconfigs_video_' . $index . '_' . $field;
				$manager->add_setting( $key, array( 'default' => '', 'sanitize_callback' => 'sanitize_textarea_field' ) );
				$manager->add_control( $key, array( 'label' => sprintf( __( 'Apex video %1$d %2$s', 'timonconfigs' ), $index, $label ), 'section' => 'timonconfigs_home', 'type' => 'description' === $field ? 'textarea' : 'text', 'description' => __( 'Describe the actual recording or your replacement image. Bundled media includes descriptive defaults.', 'timonconfigs' ) ) );
			}
			$manager->add_setting(
				'timonconfigs_video_' . $index . '_title',
				array(
					'default'           => sprintf( 'Apex Legends Gameplay %02d', $index ),
					'sanitize_callback' => 'sanitize_text_field',
				)
			);
			$manager->add_control(
				'timonconfigs_video_' . $index . '_title',
				array(
					'label'   => sprintf( __( 'Apex video %d title', 'timonconfigs' ), $index ),
					'section' => 'timonconfigs_home',
				)
			);

			$manager->add_setting(
				'timonconfigs_video_' . $index . '_device',
				array(
					'default'           => __( 'Apex Legends · Gameplay showcase', 'timonconfigs' ),
					'sanitize_callback' => 'sanitize_text_field',
				)
			);
			$manager->add_control(
				'timonconfigs_video_' . $index . '_device',
				array(
					'label'   => sprintf( __( 'Apex video %d device label', 'timonconfigs' ), $index ),
					'section' => 'timonconfigs_home',
				)
			);


			$manager->add_setting( 'timonconfigs_video_' . $index . '_poster', array(
				'default' => get_template_directory_uri() . '/assets/images/apex-demo-0' . $index . '.jpg',
				'sanitize_callback' => 'esc_url_raw',
			) );
			$manager->add_control( new WP_Customize_Image_Control( $manager, 'timonconfigs_video_' . $index . '_poster', array(
				'label' => sprintf( __( 'Apex video %d poster', 'timonconfigs' ), $index ),
				'section' => 'timonconfigs_home',
			) ) );

			$manager->add_setting(
				'timonconfigs_video_' . $index . '_url',
				array(
					'default'           => get_template_directory_uri() . '/assets/video/apex-demo-0' . $index . '.mp4',
					'sanitize_callback' => 'esc_url_raw',
				)
			);
			$manager->add_control(
				new WP_Customize_Upload_Control(
					$manager,
					'timonconfigs_video_' . $index . '_url',
					array(
						'label'     => sprintf( __( 'Apex video %d MP4', 'timonconfigs' ), $index ),
						'section'   => 'timonconfigs_home',
					)
				)
			);
		}
	}
);

