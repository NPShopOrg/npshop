{{Form::model($permission, array('route' => array('permission.update', $permission->id), 'method' => 'PUT')) }}
<div class="row">
    <div class="col-12">
        <div class="form-group">
            {{Form::label('name',__('Name'),['class'=>'form-label'])}}
            {{Form::text('name',null,array('class'=>'form-control frm-control-line','placeholder'=>__('Enter Permission Name')))}}
            @error('name')
            <span class="invalid-name" role="alert">
                    <strong class="text-danger">{{ $message }}</strong>
                </span>
            @enderror
        </div>
    </div>
</div>
<div class="modal-footer">
    <button type="button" class="btn  btn-light"
        data-bs-dismiss="modal">{{ __('Fechar') }}</button>
        {{Form::submit(__('Update'),array('class'=>'btn btn-primary '))}}
</div>
{{Form::close()}}
