<?php

/**
 * Main Plugin Orchestrator Class.
 *
 * @package DekaCommentThreadOrganizer
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
	exit;
}

final class DCTO_Plugin {
	private static ?self $instance = null;
	private DCTO_Admin $admin;
	private DCTO_Ajax $ajax;
	private DCTO_Renderer $renderer;

	public static function get_instance(): self {
		return self::$instance ??= new self();
	}

	private function __construct() {
		$this->renderer = new DCTO_Renderer();
		$this->admin    = new DCTO_Admin();
		$this->ajax     = new DCTO_Ajax($this->renderer);
	}

	public function run(): void {
		$this->admin->register_hooks();
		$this->ajax->register_hooks();
	}
}