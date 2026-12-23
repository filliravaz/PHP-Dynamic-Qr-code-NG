    <!-- Input forms -->
    <div class="col-sm-12 mb-2">
        <div class="alert alert-danger py-2 px-3 small">
            <i class="fas fa-heartbeat mr-1"></i> <strong>Medical ID</strong> encodes crucial emergency medical details to help first responders and caregivers in an emergency.
        </div>
        <div class="row">
            <div class="col-12 col-md-4">
                <div class="form-group">
                    <?php echo renderFormInput('medical', 'name', 'Full Patient / Person Name *', [
                        'type' => 'text',
                        'placeholder' => 'Jane Doe',
                        'required' => true,
                        'autocomplete' => 'name',
                    ]); ?>
                </div>
            </div>
            <div class="col-12 col-md-3">
                <div class="form-group">
                    <?php $fieldId = formScopedId('medical', 'blood_type'); $selectedBloodType = oldInputValue('blood_type'); ?>
                    <?php echo renderFormLabel($fieldId, 'Blood Type'); ?>
                    <select id="<?php echo $fieldId; ?>" name="blood_type" class="form-control<?php echo hasActiveFieldError('blood_type') ? ' is-invalid' : ''; ?>"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'blood_type'); ?>>
                        <option value=""<?php echo $selectedBloodType === '' ? ' selected' : ''; ?>>Unknown / Not Specified</option>
                        <option value="A+"<?php echo $selectedBloodType === 'A+' ? ' selected' : ''; ?>>A+</option>
                        <option value="A-"<?php echo $selectedBloodType === 'A-' ? ' selected' : ''; ?>>A-</option>
                        <option value="B+"<?php echo $selectedBloodType === 'B+' ? ' selected' : ''; ?>>B+</option>
                        <option value="B-"<?php echo $selectedBloodType === 'B-' ? ' selected' : ''; ?>>B-</option>
                        <option value="AB+"<?php echo $selectedBloodType === 'AB+' ? ' selected' : ''; ?>>AB+</option>
                        <option value="AB-"<?php echo $selectedBloodType === 'AB-' ? ' selected' : ''; ?>>AB-</option>
                        <option value="O+"<?php echo $selectedBloodType === 'O+' ? ' selected' : ''; ?>>O+</option>
                        <option value="O-"<?php echo $selectedBloodType === 'O-' ? ' selected' : ''; ?>>O-</option>
                    </select>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'blood_type'); ?>
                </div>
            </div>
            <div class="col-12 col-md-5">
                <div class="form-group">
                    <?php $fieldId = formScopedId('medical', 'emergency_contact'); ?>
                    <?php echo renderFormLabel($fieldId, 'Emergency Contact (Name & Phone)', '', false, true); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="emergency_contact" value="<?php echo htmlspecialchars(oldInputValue('emergency_contact'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('emergency_contact') ? ' is-invalid' : ''; ?>" placeholder="John Doe (Spouse) +1 555-0199" required="required" aria-required="true"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'emergency_contact'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'emergency_contact'); ?>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 col-md-6">
                <div class="form-group">
                    <?php $fieldId = formScopedId('medical', 'allergies'); ?>
                    <?php echo renderFormLabel($fieldId, 'Known Allergies (Food, Meds, Insects)'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="allergies" value="<?php echo htmlspecialchars(oldInputValue('allergies'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('allergies') ? ' is-invalid' : ''; ?>" placeholder="Penicillin, Peanuts, Bee stings"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'allergies'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'allergies'); ?>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="form-group">
                    <?php $fieldId = formScopedId('medical', 'medications'); ?>
                    <?php echo renderFormLabel($fieldId, 'Current Medications'); ?>
                    <input type="text" id="<?php echo $fieldId; ?>" name="medications" value="<?php echo htmlspecialchars(oldInputValue('medications'), ENT_QUOTES, 'UTF-8'); ?>" class="form-control<?php echo hasActiveFieldError('medications') ? ' is-invalid' : ''; ?>" placeholder="Insulin, Aspirin 81mg"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'medications'); ?>>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'medications'); ?>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 col-md-8">
                <div class="form-group">
                    <?php $fieldId = formScopedId('medical', 'notes'); ?>
                    <?php echo renderFormLabel($fieldId, 'Critical Medical Notes / Conditions'); ?>
                    <textarea id="<?php echo $fieldId; ?>" name="notes" class="form-control<?php echo hasActiveFieldError('notes') ? ' is-invalid' : ''; ?>" rows="2" placeholder="Type 1 Diabetic, wears pacemaker, organ donor"<?php echo renderFieldValidationAttrs($fieldId, getActiveFieldErrors(), 'notes'); ?>><?php echo htmlspecialchars(oldInputValue('notes'), ENT_QUOTES, 'UTF-8'); ?></textarea>
                    <?php echo renderFieldErrorFeedback($fieldId, getActiveFieldErrors(), 'notes'); ?>
                </div>
            </div>
        </div>
    </div>
