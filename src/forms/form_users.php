<fieldset>
    <div class="col-sm-4">
        <div class="form-group">
            <label for="username">Username *</label>
            <div class="input-group">
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fa fa-user"></i></span>
                </div>
                
                <input type="text" id="username" name="username" placeholder="Username" class="form-control" required="required" value="<?php echo ($edit) ? htmlspecialchars($user['username'], ENT_QUOTES, 'UTF-8') : ''; ?>" autocomplete="off">
            </div>
        </div>
    </div>
    
    <div class="col-sm-4">
        <div class="form-group">
            <label for="password">Password <?php echo ($edit) ? '' : '*'; ?></label>
            <div class="input-group">
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fa fa-lock"></i></span>
                </div>
                
                <input type="password" id="password" name="password" placeholder="<?php echo ($edit) ? 'Leave blank to keep current password' : 'Password'; ?>" class="form-control" <?php echo ($edit) ? '' : 'required="required"'; ?> autocomplete="new-password">
            </div>
        </div>
    </div>

    <div class="col-sm-4">
        <?php
        echo renderRadioGroup(
            'User type *',
            'type',
            [
                ['value' => 'super', 'label' => 'Super admin', 'id' => 'user_type_super'],
                ['value' => 'admin', 'label' => 'Admin', 'id' => 'user_type_admin'],
            ],
            $edit ? ($user['type'] ?? null) : null,
            ['inline' => false, 'required' => true]
        );
        ?>
    </div>
    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>"/>
    <?php if($edit) { ?>
        <input type="hidden" name="id" value="<?php echo (int)$user['id'];?>"/>
        <input type="hidden" name="edit" value="true"/>
    <?php } ?>
</fieldset>
