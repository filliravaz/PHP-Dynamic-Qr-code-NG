<!-- Input forms -->
    <div class="col-sm-4">
        <div class="form-group">
            <?php echo renderFormInput('skype', 'username', 'Skype username', [
                'type' => 'text',
                'name' => 'skype_username',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'section-skype username',
                'required' => true,
            ]); ?>
        </div>
    </div>
