<!-- Input forms -->
<div class="col-sm-12 mb-2">
    <div class="row">

    <div class="col-6 col-md-3">
        <div class="form-group">
            <?php $fieldId = formScopedId('email', 'email'); ?>
            <?php echo renderFormLabel($fieldId, 'Send to', '', false, true); ?>
            <input type="email" id="<?php echo $fieldId; ?>" name="email" value="" placeholder="E-mail" class="form-control" required aria-required="true">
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
            <?php echo renderFormLabel($fieldId, 'Message', '', false, true); ?>
            <textarea id="<?php echo $fieldId; ?>" class="form-control" name="message" rows="5" placeholder="" required aria-required="true"></textarea>
        </div>
    </div>
