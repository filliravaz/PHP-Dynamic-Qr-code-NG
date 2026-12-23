<!-- Input forms -->
<!-- First row -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'full_name', 'Full name', [
                'type' => 'text',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'name',
                'required' => true,
            ]); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'nickname', 'Nickname', [
                'type' => 'text',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'nickname',
            ]); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'email', 'Email', [
                'type' => 'email',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'email',
            ]); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'website', 'Website', [
                'type' => 'url',
                'value' => '',
                'placeholder' => 'https://google.it',
                'autocomplete' => 'url',
            ]); ?>
        </div>
    </div>
    
    </div>
</div>

<!-- Second row -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'phone', 'Phone', [
                'type' => 'tel',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'tel',
                'required' => true,
            ]); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'home_phone', 'Home Phone', [
                'type' => 'tel',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'home tel',
            ]); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'work_phone', 'Work phone', [
                'type' => 'tel',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'work tel',
            ]); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'company', 'Company', [
                'type' => 'text',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'organization',
            ]); ?>
        </div>
    </div>
    
    </div>
</div>

<!-- Third row -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'role', 'Role', [
                'type' => 'text',
                'value' => '',
                'placeholder' => 'CEO, CFO, COO',
                'autocomplete' => 'organization-title',
            ]); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'categories'); ?>
            <?php echo renderFormLabel($fieldId, 'Categories'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="categories" value="<?php echo htmlspecialchars(oldInputValue('categories'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="A list of tags" class="form-control<?php echo hasActiveFieldError('categories') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'categories'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'categories'); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'note'); ?>
            <?php echo renderFormLabel($fieldId, 'Note'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="note" value="<?php echo htmlspecialchars(oldInputValue('note'), ENT_QUOTES, 'UTF-8'); ?>" placeholder="" class="form-control<?php echo hasActiveFieldError('note') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'note'); ?>>
            <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'note'); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'photo', 'Photo', [
                'type' => 'url',
                'value' => '',
                'placeholder' => 'Enter the url of the photo',
                'autocomplete' => 'photo',
            ]); ?>
        </div>
    </div>
    
    </div>
</div>

<!-- Fourth row -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'address', 'Address', [
                'type' => 'text',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'street-address',
            ]); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'city', 'City', [
                'type' => 'text',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'address-level2',
            ]); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'post_code', 'Post Code', [
                'type' => 'text',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'postal-code',
            ]); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('vcard', 'state', 'State', [
                'type' => 'text',
                'value' => '',
                'placeholder' => '',
                'autocomplete' => 'address-level1',
            ]); ?>
        </div>
    </div>
    
    </div>
</div>
