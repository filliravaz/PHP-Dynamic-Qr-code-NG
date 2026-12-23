<?php
if (!function_exists('renderRequiredFieldsLegend')) {
    require_once BASE_PATH . '/helpers/helpers.php';
}
$userFieldErrors = getActiveFieldErrors();
$usernameVal = oldInputValue('username', $edit ? (string)$user['username'] : '');
$usernameError = $userFieldErrors['username'] ?? '';
$passwordError = $userFieldErrors['password'] ?? '';
$typeDefault = $edit ? (string)($user['type'] ?? '') : '';
$typeVal = oldInputValue('type', $typeDefault);
$typeError = $userFieldErrors['type'] ?? '';
?>
<fieldset>
    <div class="col-sm-12">
        <?php echo renderRequiredFieldsLegend(); ?>
        <?php echo renderActiveFormRecoveryAlert($edit ? 'updating the user' : 'creating the user'); ?>
    </div>
    <div class="col-sm-4">
        <div class="form-group">
            <label for="username">Username *</label>
            <div class="input-group">
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fa fa-user" aria-hidden="true"></i></span>
                </div>
                
                <input type="text" id="username" name="username" placeholder="Username" class="form-control<?php echo $usernameError !== '' ? ' is-invalid' : ''; ?>" required="required" value="<?php echo htmlspecialchars($usernameVal, ENT_QUOTES, 'UTF-8'); ?>" autocomplete="off"<?php echo renderFieldValidationAttrs('username', getActiveFieldErrors(), 'username'); ?>>
            </div>
            <?php echo renderFieldErrorFeedback('username', getActiveFieldErrors(), 'username'); ?>
        </div>
    </div>
    
    <div class="col-sm-4">
        <div class="form-group">
            <label for="password">Password <?php echo ($edit) ? '' : '*'; ?></label>
            <div class="input-group">
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fa fa-lock" aria-hidden="true"></i></span>
                </div>
                
                <input type="password" id="password" name="password" placeholder="<?php echo ($edit) ? 'Leave blank to keep current password' : 'Password'; ?>" class="form-control<?php echo $passwordError !== '' ? ' is-invalid' : ''; ?>" <?php echo ($edit) ? '' : 'required="required"'; ?> autocomplete="new-password"<?php echo renderFieldValidationAttrs('password', getActiveFieldErrors(), 'password'); ?>>
            </div>
            <?php echo renderFieldErrorFeedback('password', getActiveFieldErrors(), 'password'); ?>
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
            $typeVal !== '' ? $typeVal : null,
            ['inline' => false, 'required' => true, 'error' => $typeError]
        );
        ?>
    </div>
    <input type="hidden" name="csrf_token" value="<?php echo getCsrfToken(); ?>"/>
    <?php if($edit) { ?>
        <input type="hidden" name="id" value="<?php echo (int)$user['id'];?>"/>
        <input type="hidden" name="edit" value="true"/>
    <?php } ?>
</fieldset>
