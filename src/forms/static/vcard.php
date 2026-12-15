<?php echo renderStaticQrFormOpen('vcard'); ?>
    <?php include BASE_PATH.'/forms/qrcode_options.php'; ?>
<!-- Input forms -->
<!-- First row -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'full_name'); ?>
            <?php echo renderFormLabel($fieldId, 'Full name *'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="full_name" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'nickname'); ?>
            <?php echo renderFormLabel($fieldId, 'Nickname'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="nickname" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'email'); ?>
            <?php echo renderFormLabel($fieldId, 'Email'); ?>
            <input type="email" id="<?php echo $fieldId; ?>" name="email" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'website'); ?>
            <?php echo renderFormLabel($fieldId, 'Website'); ?>
            <input type="url" id="<?php echo $fieldId; ?>" name="website" value="" placeholder="https://google.it" class="form-control">
        </div>
    </div>
    
    </div>
</div>

<!-- Second row -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'phone'); ?>
            <?php echo renderFormLabel($fieldId, 'Phone *'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="phone" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'home_phone'); ?>
            <?php echo renderFormLabel($fieldId, 'Home Phone'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="home_phone" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'work_phone'); ?>
            <?php echo renderFormLabel($fieldId, 'Work phone'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="work_phone" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'company'); ?>
            <?php echo renderFormLabel($fieldId, 'Company'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="company" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    </div>
</div>

<!-- Third row -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'role'); ?>
            <?php echo renderFormLabel($fieldId, 'Role'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="role" value="" placeholder="CEO, CFO, COO" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'categories'); ?>
            <?php echo renderFormLabel($fieldId, 'Categories'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="categories" value="" placeholder="A list of tags" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'note'); ?>
            <?php echo renderFormLabel($fieldId, 'Note'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="note" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'photo'); ?>
            <?php echo renderFormLabel($fieldId, 'Photo'); ?>
            <input type="url" id="<?php echo $fieldId; ?>" name="photo" value="" placeholder="Enter the url of the photo" class="form-control">
        </div>
    </div>
    
    </div>
</div>

<!-- Fourth row -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'address'); ?>
            <?php echo renderFormLabel($fieldId, 'Address'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="address" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'city'); ?>
            <?php echo renderFormLabel($fieldId, 'City'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="city" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'post_code'); ?>
            <?php echo renderFormLabel($fieldId, 'Post Code'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="post_code" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('vcard', 'state'); ?>
            <?php echo renderFormLabel($fieldId, 'State'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="state" value="" placeholder="" class="form-control">
        </div>
    </div>
    
    </div>
</div>

<div class="col-sm-12 mb-2">
    <div class="row">
        <div class="col-6 col-md-3">
            <button type="submit" class="btn btn-primary">Submit</button>
        </div>    
    </div>
</div>
                
</form>
