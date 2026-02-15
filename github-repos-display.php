<?php
/**
 * Plugin Name: GitHub Repos Display
 * Plugin URI: https://github.com/adambeksa
 * Description: Wyświetla publiczne repozytoria z GitHub za pomocą shortcode [github_repos]
 * Version: 1.0.0
 * Author: Adam Beksa
 * Author URI: https://github.com/adambeksa
 * License: GPL v2 or later
 * Text Domain: github-repos-display
 */

if (!defined('ABSPATH')) {
    exit;
}

class GitHub_Repos_Display {
    
    private $option_name = 'github_repos_settings';
    
    public function __construct() {
        add_shortcode('github_repos', array($this, 'display_repos_shortcode'));
        
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        
        add_action('wp_enqueue_scripts', array($this, 'enqueue_styles'));
    }
    
    public function fetch_repos($username, $limit = 100) {
        // Check cache
        $cache_key = 'github_repos_' . $username;
        $cached_repos = get_transient($cache_key);
        
        if ($cached_repos !== false) {
            return $cached_repos;
        }
        
        // Fetch data from API
        $api_url = "https://api.github.com/users/{$username}/repos?sort=updated&per_page={$limit}";
        
        $response = wp_remote_get($api_url, array(
            'headers' => array(
                'User-Agent' => 'WordPress-GitHub-Plugin'
            ),
            'timeout' => 15
        ));
        
        if (is_wp_error($response)) {
            return new WP_Error('api_error', 'Nie udało się połączyć z GitHub API');
        }
        
        $body = wp_remote_retrieve_body($response);
        $repos = json_decode($body, true);
        
        if (empty($repos) || !is_array($repos)) {
            return new WP_Error('no_repos', 'Nie znaleziono repozytoriów');
        }
        
        // Save in cache for 12 hours
        set_transient($cache_key, $repos, 12 * HOUR_IN_SECONDS);
        
        return $repos;
    }
    
    public function display_repos_shortcode($atts) {
        $atts = shortcode_atts(array(
            'username' => $this->get_option('username', ''),
            'limit' => $this->get_option('limit', 100)
        ), $atts);
        
        if (empty($atts['username'])) {
            return '<div class="github-repos-error">Proszę podać nazwę użytkownika GitHub w ustawieniach lub w shortcode.</div>';
        }

        $repos = $this->fetch_repos($atts['username'], $atts['limit']);
        
        if (is_wp_error($repos)) {
            return '<div class="github-repos-error">' . esc_html($repos->get_error_message()) . '</div>';
        }
        
        ob_start();
        ?>
        <div class="github-repos-container">
            <div class="github-repos-grid">
                <?php foreach ($repos as $repo): ?>
                    <div class="github-repo-card">
                        <div class="repo-header">
                            <h3 class="repo-name">
                                <a href="<?php echo esc_url($repo['html_url']); ?>" target="_blank" rel="noopener noreferrer">
                                    <?php echo esc_html($repo['name']); ?>
                                </a>
                            </h3>
                        </div>
                        
                        <?php if (!empty($repo['description'])): ?>
                            <p class="repo-description"><?php echo esc_html($repo['description']); ?></p>
                        <?php else: ?>
                            <p class="repo-description repo-no-description">Brak opisu</p>
                        <?php endif; ?>
                        
                        <div class="repo-meta">
                            <?php if (!empty($repo['language'])): ?>
                                <span class="repo-language">
                                    <span class="language-dot" style="background-color: <?php echo $this->get_language_color($repo['language']); ?>"></span>
                                    <?php echo esc_html($repo['language']); ?>
                                </span>
                            <?php endif; ?>
                            
                            <span class="repo-stars">
                                <svg class="repo-icon" viewBox="0 0 16 16" width="16" height="16">
                                    <path fill="currentColor" d="M8 .25a.75.75 0 01.673.418l1.882 3.815 4.21.612a.75.75 0 01.416 1.279l-3.046 2.97.719 4.192a.75.75 0 01-1.088.791L8 12.347l-3.766 1.98a.75.75 0 01-1.088-.79l.72-4.194L.818 6.374a.75.75 0 01.416-1.28l4.21-.611L7.327.668A.75.75 0 018 .25z"/>
                                </svg>
                                <?php echo number_format($repo['stargazers_count']); ?>
                            </span>
                            
                            <span class="repo-forks">
                                <svg class="repo-icon" viewBox="0 0 16 16" width="16" height="16">
                                    <path fill="currentColor" d="M5 3.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm0 2.122a2.25 2.25 0 10-1.5 0v.878A2.25 2.25 0 005.75 8.5h1.5v2.128a2.251 2.251 0 101.5 0V8.5h1.5a2.25 2.25 0 002.25-2.25v-.878a2.25 2.25 0 10-1.5 0v.878a.75.75 0 01-.75.75h-4.5A.75.75 0 015 6.25v-.878zm3.75 7.378a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm3-8.75a.75.75 0 100-1.5.75.75 0 000 1.5z"/>
                                </svg>
                                <?php echo number_format($repo['forks_count']); ?>
                            </span>
                        </div>
                        
                        <div class="repo-footer">
                            <span class="repo-updated">
                                Zaktualizowano: <?php echo human_time_diff(strtotime($repo['updated_at']), current_time('timestamp')); ?> temu
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
    
    private function get_language_color($language) {
        $colors = array(
            'JavaScript' => '#f1e05a',
            'TypeScript' => '#2b7489',
            'Python' => '#3572A5',
            'Java' => '#b07219',
            'PHP' => '#4F5D95',
            'C++' => '#f34b7d',
            'C' => '#555555',
            'C#' => '#178600',
            'Ruby' => '#701516',
            'Go' => '#00ADD8',
            'Rust' => '#dea584',
            'Swift' => '#ffac45',
            'Kotlin' => '#F18E33',
            'HTML' => '#e34c26',
            'CSS' => '#563d7c',
            'Vue' => '#41b883',
            'React' => '#61dafb',
        );
        
        return isset($colors[$language]) ? $colors[$language] : '#586069';
    }

    // WP settings in admin panel
    public function add_admin_menu() {
        add_options_page(
            'GitHub Repos Settings',
            'GitHub Repos',
            'manage_options',
            'github-repos-display',
            array($this, 'settings_page')
        );
    }
    
    public function register_settings() {
        register_setting('github_repos_settings_group', $this->option_name);
    }
    
    public function settings_page() {
        ?>
        <div class="wrap">
            <h1>GitHub Repos Display - Ustawienia</h1>
            
            <?php if (isset($_POST['clear_cache']) && check_admin_referer('github_clear_cache')): ?>
                <?php
                global $wpdb;
                $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_github_repos_%' OR option_name LIKE '_transient_timeout_github_repos_%'");
                ?>
                <div class="notice notice-success"><p>Cache został wyczyszczony!</p></div>
            <?php endif; ?>
            
            <form method="post" action="options.php">
                <?php settings_fields('github_repos_settings_group'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="github_username">Nazwa użytkownika GitHub</label>
                        </th>
                        <td>
                            <input type="text" 
                                   id="github_username" 
                                   name="<?php echo $this->option_name; ?>[username]" 
                                   value="<?php echo esc_attr($this->get_option('username', '')); ?>" 
                                   class="regular-text">
                            <p class="description">Wprowadź nazwę użytkownika GitHub, którego repozytoria chcesz wyświetlać.</p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="github_limit">Limit repozytoriów</label>
                        </th>
                        <td>
                            <input type="number" 
                                   id="github_limit" 
                                   name="<?php echo $this->option_name; ?>[limit]" 
                                   value="<?php echo esc_attr($this->get_option('limit', 100)); ?>" 
                                   min="1" 
                                   max="100" 
                                   class="small-text">
                            <p class="description">Maksymalna liczba repozytoriów do wyświetlenia (1-100).</p>
                        </td>
                    </tr>
                </table>
                
                <?php submit_button(); ?>
            </form>
            
            <hr>
            
            <h2>Wyczyść Cache</h2>
            <p>Repozytoria są cache'owane przez 12 godzin. Możesz wyczyścić cache, aby pobrać najnowsze dane.</p>
            
            <form method="post">
                <?php wp_nonce_field('github_clear_cache'); ?>
                <input type="hidden" name="clear_cache" value="1">
                <?php submit_button('Wyczyść Cache', 'secondary'); ?>
            </form>
            
            <hr>
            
            <h2>Jak używać</h2>
            <p>Użyj shortcode <code>[github_repos]</code> w dowolnym poście lub stronie, aby wyświetlić repozytoria.</p>
            <p>Możesz również użyć parametrów:</p>
            <ul>
                <li><code>[github_repos username="inna_nazwa"]</code> - wyświetl repozytoria innego użytkownika</li>
                <li><code>[github_repos limit="10"]</code> - ogranicz liczbę wyświetlanych repozytoriów</li>
            </ul>
        </div>
        <?php
    }
    
    private function get_option($key, $default = '') {
        $options = get_option($this->option_name, array());
        return isset($options[$key]) ? $options[$key] : $default;
    }

    public function enqueue_styles() {
        wp_enqueue_style(
            'github-repos-display',
            plugin_dir_url(__FILE__) . 'assets/css/style.css',
            array(),
            '1.0.0'
        );
    }
}

new GitHub_Repos_Display();
