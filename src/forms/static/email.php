<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php echo renderFormInput('email', 'email', 'Send to *', [
                'type' => 'email',
                'value' => '',
                'placeholder' => 'E-mail',
                'autocomplete' => 'email',
            ]); ?>
        </div>
    </div>
    
    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('email', 'subject'); ?>
            <?php echo renderFormLabel($fieldId, 'Subject'); ?>
            <input type="text" id="<?php echo $fieldId; ?>" name="subject" value="" placeholder="" class="form-control">
        </div>
    </div>
    </div>
</div>

<div class="col-sm-6">
        <div class="form-group">
            <?php $fieldId = formScopedId('email', 'message'); ?>
            <?php echo renderFormLabel($fieldId, 'Message *'); ?>
            <textarea id="<?php echo $fieldId; ?>" class="form-control" name="message" rows="5" placeholder=""></textarea>
        </div>
    </div>
