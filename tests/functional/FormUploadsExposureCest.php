<?php

/**
 * Regression: files uploaded through a form FileUpload field must not be discoverable.
 *
 * They used to be saved under their original name in uploads/YYYY/MM and registered as 'inherit'
 * attachments, which let anonymous visitors list and download them through /wp/v2/media.
 */
class FormUploadsExposureCest
{
    public function _before(FunctionalTester $I)
    {
        wp_cache_flush();
    }

    public function uploadsAreStoredInTheDedicatedFolder(FunctionalTester $I)
    {
        $storage = new Brizy_Editor_Forms_UploadStorage();
        $dirs    = $storage->filterUploadDir([
            'path'    => '/var/uploads/2026/12',
            'url'     => 'http://site.test/uploads/2026/12',
            'subdir'  => '/2026/12',
            'basedir' => '/var/uploads',
            'baseurl' => 'http://site.test/uploads',
        ]);

        $I->assertEquals('/var/uploads/brizy/form-uploads', $dirs['path']);
        $I->assertEquals('http://site.test/uploads/brizy/form-uploads', $dirs['url']);
        $I->assertEquals('/brizy/form-uploads', $dirs['subdir']);
    }

    public function storedFileNameCanNotBeGuessed(FunctionalTester $I)
    {
        $storage = new Brizy_Editor_Forms_UploadStorage();
        $first   = $storage->uniqueFilename(sys_get_temp_dir(), 'resume.pdf', '.pdf');
        $second  = $storage->uniqueFilename(sys_get_temp_dir(), 'resume.pdf', '.pdf');

        $I->assertRegExp('/^resume-[a-z0-9]{32}\.pdf$/', $first);
        $I->assertNotEquals($first, $second, 'Two uploads of the same file must not share a name');
    }

    public function longMultiByteFileNameStaysValidUtf8(FunctionalTester $I)
    {
        $storage  = new Brizy_Editor_Forms_UploadStorage();
        $filename = $storage->uniqueFilename(sys_get_temp_dir(), str_repeat('履', 120) . '.pdf', '.pdf');

        $I->assertTrue(mb_check_encoding($filename, 'UTF-8'));
        $I->assertLessThan(255, strlen($filename));
    }

    public function deleteRemovesOnlyFilesFromTheDedicatedFolder(FunctionalTester $I)
    {
        $storage = new Brizy_Editor_Forms_UploadStorage();
        $uploads = wp_upload_dir();
        $dir     = $uploads['basedir'] . Brizy_Editor_Forms_UploadStorage::SUBDIR;
        wp_mkdir_p($dir);

        file_put_contents($dir . '/cv-abc.txt', 'x');
        file_put_contents($dir . '/index.php', '<?php');
        file_put_contents($uploads['basedir'] . '/outside-abc.txt', 'x');
        $base = $uploads['baseurl'];

        $I->assertFalse($storage->delete($base . '/outside-abc.txt'));
        $I->assertFalse($storage->delete($base . '/brizy/form-uploads/../outside-abc.txt'));
        $I->assertFalse($storage->delete($base . '/brizy/form-uploads/index.php'));
        $I->assertFileExists($uploads['basedir'] . '/outside-abc.txt');
        $I->assertFileExists($dir . '/index.php');

        $I->assertTrue($storage->delete($base . '/brizy/form-uploads/cv-abc.txt'));
        $I->assertFileNotExists($dir . '/cv-abc.txt');

        unlink($uploads['basedir'] . '/outside-abc.txt');
    }

    public function deletingALeadDeletesItsUploadedFiles(FunctionalTester $I)
    {
        $uploads = wp_upload_dir();
        $dir     = $uploads['basedir'] . Brizy_Editor_Forms_UploadStorage::SUBDIR;
        wp_mkdir_p($dir);
        file_put_contents($dir . '/a-111.txt', 'x');
        file_put_contents($dir . '/b-222.txt', 'x');

        $url    = $uploads['baseurl'] . '/brizy/form-uploads/';
        $leadId = wp_insert_post([
            'post_type'    => Brizy_Admin_FormEntries::CP_FORM_ENTRY,
            'post_status'  => 'publish',
            'post_content' => wp_slash(json_encode([
                'formId'   => 'f',
                'formData' => [['name' => 'cv', 'type' => 'FileUpload', 'value' => $url . 'a-111.txt, ' . $url . 'b-222.txt']],
            ])),
        ]);

        wp_delete_post($leadId, true);

        $I->assertFileNotExists($dir . '/a-111.txt');
        $I->assertFileNotExists($dir . '/b-222.txt');
    }

    private function form($withIntegration = true)
    {
        $form = new Brizy_Editor_Forms_Form();

        if ($withIntegration) {
            $form->addIntegration(new Brizy_Editor_Forms_WordpressIntegration());
        }

        return $form;
    }

    private function submitFiles(array $fields, array $files, $form = null)
    {
        $_FILES = $files;
        $api    = (new ReflectionClass('Brizy_Editor_Forms_Api'))->newInstanceWithoutConstructor();

        try {
            $api->handleFileTypeFields(json_decode(json_encode($fields)), $form ?: $this->form());
        } catch (Exception $e) {
            return $e->getMessage();
        } finally {
            $_FILES = [];
        }

        return null;
    }

    private function file($count = 1, $size = 3)
    {
        return [
            'name'     => array_fill(0, $count, 'cv.txt'),
            'type'     => array_fill(0, $count, 'text/plain'),
            'tmp_name' => array_fill(0, $count, '/tmp/does-not-exist'),
            'error'    => array_fill(0, $count, UPLOAD_ERR_OK),
            'size'     => array_fill(0, $count, $size),
        ];
    }

    public function oneFieldAcceptsOneFile(FunctionalTester $I)
    {
        $error = $this->submitFiles([['name' => 'cv', 'type' => 'FileUpload']], ['cv' => $this->file(2)]);

        $I->assertEquals('Too many files uploaded.', $error);
    }

    public function uploadFieldsPerSubmissionAreLimited(FunctionalTester $I)
    {
        $fields = $files = [];
        for ($i = 0; $i < 11; $i++) {
            $fields[]       = ['name' => "f$i", 'type' => 'FileUpload'];
            $files["f$i"] = $this->file();
        }

        $I->assertEquals('Too many files uploaded.', $this->submitFiles($fields, $files));
    }

    public function oversizedFileIsRejected(FunctionalTester $I)
    {
        $error = $this->submitFiles(
            [['name' => 'cv', 'type' => 'FileUpload']],
            ['cv' => $this->file(1, wp_max_upload_size() + 1)]
        );

        $I->assertEquals('The uploaded file exceeds the maximum allowed size.', $error);
    }

    public function uploadFieldValueSentByTheClientIsDiscarded(FunctionalTester $I)
    {
        $fields = json_decode(json_encode([['name' => 'cv', 'type' => 'FileUpload', 'value' => 'http://evil.example/x']]));
        $api    = (new ReflectionClass('Brizy_Editor_Forms_Api'))->newInstanceWithoutConstructor();

        $fields = $api->handleFileTypeFields($fields, $this->form());

        $I->assertSame('', $fields[0]->value);
    }

    public function uploadFieldValueIsDiscardedWhenTheFieldHasNoUsableName(FunctionalTester $I)
    {
        $fields = json_decode(json_encode([
            ['type' => 'FileUpload', 'label' => 'CV', 'value' => 'http://evil.example/x'],
            ['type' => 'FileUpload', 'name' => null, 'value' => 'http://evil.example/y'],
            ['type' => 'FileUpload', 'name' => ['cv'], 'value' => 'http://evil.example/z'],
        ]));
        $api    = (new ReflectionClass('Brizy_Editor_Forms_Api'))->newInstanceWithoutConstructor();

        $fields = $api->handleFileTypeFields($fields, $this->form());

        foreach ($fields as $field) {
            $I->assertSame('', $field->value);
        }
    }

    public function formWithoutIntegrationsKeepsNoFiles(FunctionalTester $I)
    {
        // the same files are rejected as too many when the form accepts the submission
        $error = $this->submitFiles(
            [['name' => 'cv', 'type' => 'FileUpload', 'value' => 'http://evil.example/x']],
            ['cv' => $this->file(2)],
            $this->form(false)
        );

        $I->assertNull($error, 'The files of a rejected submission must not be processed');
    }

    public function submitDataFiltersRunBeforeTheIntegrationsCheck(FunctionalTester $I)
    {
        // the lead is saved by a brizy_form_submit_data filter, it must run for a form without integrations too
        $source = file_get_contents((new ReflectionClass('Brizy_Editor_Forms_Api'))->getFileName());
        $filter = strpos($source, "apply_filters('brizy_form_submit_data'");
        $reject = strpos($source, "'The form has no integrations.'");

        $I->assertNotFalse($filter);
        $I->assertNotFalse($reject);
        $I->assertLessThan($reject, $filter);
    }

    public function migrationHidesLegacyUploadsFromTheMediaEndpoint(FunctionalTester $I)
    {
        $uploadId = $I->havePostInDatabase([
            'post_type'   => 'attachment',
            'post_status' => 'inherit',
            'post_title'  => 'legacy-form-upload',
            'meta_input'  => ['brizy-form-upload' => 1],
        ]);
        $mediaId  = $I->havePostInDatabase([
            'post_type'   => 'attachment',
            'post_status' => 'inherit',
            'post_title'  => 'regular-media',
        ]);

        $usedId   = $I->havePostInDatabase([
            'post_type'   => 'attachment',
            'post_status' => 'inherit',
            'post_title'  => 'form-upload-used-in-a-page',
            'meta_input'  => ['brizy-form-upload' => 1, 'brizy_attachment_uid' => 'wp-used-upload'],
        ]);

        (new Brizy_Admin_Migrations_FormUploadsPrivateMigration())->execute();

        $I->seePostInDatabase(['ID' => $usedId, 'post_status' => 'inherit']);
        $I->seePostInDatabase(['ID' => $uploadId, 'post_status' => 'private']);
        $I->seePostInDatabase(['ID' => $mediaId, 'post_status' => 'inherit']);

        $I->sendGET('/?rest_route=/wp/v2/media/' . $uploadId);
        $I->seeResponseCodeIs(401);

        $I->sendGET('/?rest_route=/wp/v2/media&per_page=100&_fields=id');
        $I->seeResponseCodeIs(200);
        $ids = array_column(json_decode($I->grabResponse(), true), 'id');
        $I->assertNotContains($uploadId, $ids, 'Legacy form upload must not be listed');
        $I->assertContains($mediaId, $ids, 'Regular media must stay listed');
    }
}
