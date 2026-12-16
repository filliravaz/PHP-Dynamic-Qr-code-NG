<div class="content-header pt-0 pb-2">
	<div class="container-fluid">
		<div class="row">
			<div class="col-12">
				<form action="">
					<div class="row align-items-end">
						    
						<!-- SEARCH -->
						<div class="col-12 col-sm-6 col-md-3 mb-2 mb-md-0">
							<?php echo renderFormLabel('input_search', 'Search', 'sr-only'); ?>
							<div class="input-group">
								<input type="text" class="form-control" placeholder="Search" id="input_search" name="search_str" value="<?php echo htmlspecialchars($search_str??'', ENT_QUOTES, 'UTF-8'); ?>">
								<div class="input-group-append">
									<span class="input-group-text">
										<i class="fas fa-search" aria-hidden="true"></i>
									</span>
								</div>
							</div>
						</div>
						
						<!-- ORDER BY -->
						<div class="col-6 col-sm-3 col-md-2 mb-2 mb-md-0">
							<?php echo renderFormLabel('input_order_by', 'Order by', 'small font-weight-bold mb-1 d-block'); ?>
							<select name="order_by" id="input_order_by" class="form-control">
                <?php
foreach ($options as $opt_value => $opt_name):
	($order_by === $opt_value) ? $selected = 'selected' : $selected = '';
	echo ' <option value="' . $opt_value . '" ' . $selected . '>' . $opt_name . '</option>';
endforeach;
?>
                            </select>
						</div>
						
						<!-- ASCENDING ORDER -->
						<div class="col-6 col-sm-3 col-md-2 mb-2 mb-md-0">
							<?php echo renderFormLabel('input_order', 'Sort direction', 'small font-weight-bold mb-1 d-block'); ?>
							<select name="order_dir" class="form-control" id="input_order">
                <option value="Asc" <?php
if (strtoupper((string)$order_dir) === 'ASC') {
	echo 'selected';
}
?> >Asc</option>
                <option value="Desc" <?php
if (strtoupper((string)$order_dir) === 'DESC') {
	echo 'selected';
}
?>>Desc</option>
                            </select>
						</div>
						
						<!-- SUBMIT -->
						<div class="col-12 col-sm-auto mb-2 mb-md-0">
							<input type="submit" value="Go" class="btn btn-primary">
						</div>
						
					</div><!-- /.row -->
				</form>
			</div><!-- /.col-12 -->
		</div><!-- /.row -->
	</div><!-- /.container-fluid -->
</div><!-- /.content header -->
		<hr>
