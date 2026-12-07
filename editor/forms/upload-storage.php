<?php

/**
 * Stores files submitted through form FileUpload fields.
 *
 * Submissions may contain sensitive documents, so the files must not be discoverable:
 * they are kept out of the media library (no attachment post, nothing for /wp/v2/media to list)
 * and are saved under an unguessable name in a dedicated folder that can not be listed.
 * The resulting URL is the only way to reach a file.
 */
class Brizy_Editor_Forms_UploadStorage
{
    const SUBDIR = '/brizy/form-uploads';

    /**
     * @param array $file A single entry in the $_FILES format.
     *
     * @return string The URL of the stored file.
     * @throws Exception
     */
    public function store($file)
    {
        if (!function_exists('wp_handle_upload')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        add_filter('upload_dir', array($this, 'filterUploadDir'));

        try {
            $result = wp_handle_upload($file, array(
                'test_form'                => false,
                'mimes'                    => apply_filters('brizy_form_upload_mimes', get_allowed_mime_types()),
                'unique_filename_callback' => array($this, 'uniqueFilename'),
            ));
        } finally {
            remove_filter('upload_dir', array($this, 'filterUploadDir'));
        }

        if (!$result || isset($result['error'])) {
            Brizy_Logger::instance()->error('Failed to handle upload', array(isset($result['error']) ? $result['error'] : null));
            throw new Exception('Failed to handle upload');
        }

        $this->preventListing(dirname($result['file']));

        return $result['url'];
    }

    /**
     * Deletes a file stored by this class. Any other URL is ignored.
     *
     * @param string $url
     *
     * @return bool
     */
    public function delete($url)
    {
        $path = (string)parse_url($url, PHP_URL_PATH);
        $name = basename($path);
        $tail = self::SUBDIR . '/' . $name;

        if (in_array($name, array('', 'index.php', 'index.html'), true) || substr($path, -strlen($tail)) !== $tail) {
            return false;
        }

        $dirs = Brizy_Admin_UploadDir::getUploadDir(null, false);
        $file = $dirs['basedir'] . $tail;

        return is_file($file) && @unlink($file);
    }

    public function filterUploadDir($dirs)
    {
        $dirs['subdir'] = self::SUBDIR;
        $dirs['path']   = $dirs['basedir'] . self::SUBDIR;
        $dirs['url']    = $dirs['baseurl'] . self::SUBDIR;

        return $dirs;
    }

    /**
     * Keeps the original name readable for the site owner and appends a random token,
     * so the URL can not be derived from the name of the submitted file.
     */
    public function uniqueFilename($dir, $name, $ext)
    {
        $base = mb_substr(basename($name, $ext), 0, 50, 'UTF-8');

        do {
            $filename = $base . '-' . strtolower(wp_generate_password(32, false)) . $ext;
        } while (file_exists($dir . '/' . $filename));

        return $filename;
    }

    private function preventListing($dir)
    {
        foreach (array('index.php' => "<?php\n// Silence is golden.\n", 'index.html' => '') as $name => $content) {
            if (!file_exists($dir . '/' . $name)) {
                @file_put_contents($dir . '/' . $name, $content);
            }
        }
    }
}
